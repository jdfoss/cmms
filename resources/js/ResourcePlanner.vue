<script setup>
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import {
  ChevronLeft,
  ChevronRight,
  Users,
  X,
  GripVertical,
  CalendarClock,
} from "lucide-vue-next";
import {
  shiftDate,
  clock,
  minute,
  weekday,
  hours,
  pattern,
  rosterGrid,
  firstGap,
} from "./planning";
const props = defineProps(["p", "orders", "week"]);
const emit = defineEmits(["open", "week"]);
const today = props.p.today;
const base = computed({
    get: () => props.week || today,
    set: (value) => emit("week", value),
  }),
  filter = ref(""),
  panel = ref(""),
  target = ref(null),
  hover = ref(""),
  notice = ref("");
const model = computed(() => props.p.tables.planning);
const monday = computed(() => shiftDate(base.value, 1 - weekday(base.value)));
const days = computed(() =>
  Array.from({ length: 7 }, (_, i) => shiftDate(monday.value, i)),
);
const date = (d) =>
  new Date(d).toLocaleDateString("en-GB", {
    day: "numeric",
    month: "short",
    timeZone: "UTC",
  });
const team = computed(() => props.p.tables.order_team);
const grid = computed(() =>
  rosterGrid(model.value, props.orders, team.value, days.value),
);
const capacity = computed(() => grid.value.reduce((n, r) => n + r.capacity, 0));
const used = computed(() => grid.value.reduce((n, r) => n + r.booked, 0));
const backlog = computed(() => props.orders.filter((o) => !o.planned_day));
const scheduled = ref(false);
const reserved = computed(() =>
  props.orders
    .filter((o) => o.planned_day)
    .sort(
      (a, b) =>
        a.planned_day.localeCompare(b.planned_day) ||
        a.start_minute - b.start_minute,
    ),
);
const visible = computed(() =>
  (scheduled.value ? reserved.value : backlog.value).filter((o) =>
    (o.name + " WO-" + o.id).toLowerCase().includes(filter.value.toLowerCase()),
  ),
);
const name = (id) =>
  props.p.tables.users.find((u) => u.id === id)?.name || "Unassigned";
const weekNames = ["Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"];
const percent = (a, b) => (b ? Math.round((a / b) * 100) : 0);
const form = useForm({
  mode: "book",
  worker: 0,
  order: null,
  version: 0,
  minutes: 60,
  day: today,
  start: 480,
  end: 960,
  week: [],
  from: today,
  to: today,
  reason: "Leave",
});
const crew = computed(() =>
  team.value
    .filter((t) => t.order_id === target.value?.id)
    .map((t) => t.user_id),
);
function gap(rows, worker, i, earliest = 0) {
  return firstGap(
    [...new Set([...crew.value, worker])].map(
      (id) => rows.find((r) => r.id === id)?.cells[i],
    ),
    form.minutes,
    earliest,
  );
}
const suggestions = computed(() => {
  if (!target.value) return [];
  const rows = rosterGrid(
    model.value,
    props.orders,
    team.value,
    days.value,
    target.value.id,
  );
  const now = new Date();
  const firstMinute =
    new Intl.DateTimeFormat("en-GB", {
      hour: "2-digit",
      minute: "2-digit",
      timeZone: props.p.settings.timezone,
    })
      .format(now)
      .split(":")
      .reduce((h, m) => Number(h) * 60 + Number(m)) + 1;
  return rows
    .flatMap((r) => {
      const options = days.value.flatMap((day, i) => {
        const start = gap(rows, r.id, i, day === today ? firstMinute : 0);
        if (start === null || day < today) return [];
        return [
          {
            worker: r.id,
            name: r.name,
            day,
            start,
            load: percent(r.booked, r.capacity),
            late: day > target.value.due,
          },
        ];
      });
      return options.slice(0, 1);
    })
    .sort(
      (a, b) =>
        Number(a.late) - Number(b.late) ||
        a.load - b.load ||
        a.day.localeCompare(b.day),
    );
});
function choose(s) {
  form.worker = s.worker;
  form.day = s.day;
  form.start = s.start;
}
function schedule(o, worker, day) {
  form.reset();
  form.clearErrors();
  target.value = o;
  panel.value = "book";
  form.order = o.id;
  form.version = o.booking_version;
  form.minutes = o.duration || Math.round(Number(o.estimate) * 60) || 60;
  form.worker = worker || o.assignee || grid.value[0]?.id;
  form.day = day || o.planned_day || o.due;
  form.start = o.start_minute ?? 480;
  if (worker) {
    const rows = rosterGrid(
      model.value,
      props.orders,
      team.value,
      days.value,
      o.id,
    );
    form.start =
      gap(rows, worker, days.value.indexOf(day)) ??
      rows.find((r) => r.id === worker).cells[days.value.indexOf(day)].start;
  } else if (!o.planned_day && suggestions.value.length) {
    choose(
      suggestions.value.find((s) => s.worker === o.assignee && !s.late) ||
        suggestions.value[0],
    );
  }
}
function drop(e, id, day) {
  hover.value = "";
  const o = props.orders.find(
    (o) => String(o.id) === e.dataTransfer.getData("text/plain"),
  );
  if (o) schedule(o, id, day);
}
function availability(id) {
  form.reset();
  form.clearErrors();
  panel.value = "shifts";
  target.value = null;
  form.mode = "week";
  form.worker = id;
  setWeek();
}
function setWeek() {
  form.week = weekNames.map((n, i) => {
    const s = pattern(model.value.shifts, form.worker, i + 1);
    return {
      off: s.start_minute === s.end_minute,
      start: s.start_minute || (!s.end_minute ? 480 : 0),
      end: s.end_minute || 960,
    };
  });
}
function save(clear = false) {
  if (panel.value === "book") form.mode = clear ? "clear" : "book";
  const msg =
    form.mode === "clear"
      ? "Returned to backlog"
      : form.mode === "book"
        ? "Work scheduled"
        : "Availability saved";
  form.post("/planning/" + props.p.site, {
    preserveScroll: true,
    onSuccess: () => {
      if (form.mode === "book") base.value = form.day;
      panel.value = "";
      notice.value = msg;
      setTimeout(() => (notice.value = ""), 2600);
    },
  });
}
</script>
<template>
  <div class="rp">
    <div class="summary card">
      <div
        v-for="[label, value] in [
          ['Week capacity', hours(capacity)],
          ['Booked', hours(used)],
          ['Available', hours(capacity - used)],
          ['Utilisation', percent(used, capacity) + '%'],
          ['Unscheduled', p.pages.orders.count],
        ]"
      >
        <small>{{ label }}</small><strong>{{ value }}</strong>
      </div>
    </div>
    <article class="card week">
      <div class="bar">
        <button
          class="outline"
          aria-label="Previous week"
          @click="base = shiftDate(base, -7)"
        >
          <ChevronLeft /></button
        ><strong
          >{{ date(days[0]) }} – {{ date(days[6]) }}
          {{ days[6].slice(0, 4) }}</strong
        >
        <button
          class="outline"
          aria-label="Next week"
          @click="base = shiftDate(base, 7)"
        >
          <ChevronRight /></button
        ><button @click="base = today">This week</button>
        <button
          class="outline right"
          :disabled="!grid.length"
          @click="availability(grid[0].id)"
        >
          <Users />Availability
        </button>
      </div>
      <div class="scroll">
        <table>
          <thead>
            <tr>
              <th>Team · {{ p.settings.timezone }}</th>
              <th v-for="(day, i) in days" :class="{ current: day === today }">
                {{ weekNames[i] }} {{ date(day) }}
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="r in grid" :key="r.id">
              <td>
                <button @click="availability(r.id)">{{ r.name }}</button><small
                  >{{ hours(r.booked) }} / {{ hours(r.capacity) }}</small
                >
                <div class="track">
                  <div
                    :style="{ width: percent(r.booked, r.capacity) + '%' }"
                  ></div>
                </div>
              </td>
              <td
                v-for="c in r.cells"
                :key="c.day"
                :data-slot="r.id + '-' + c.day"
                :class="{
                  off: !c.capacity,
                  over: hover === r.id + '-' + c.day,
                }"
                @dragover.prevent="hover = r.id + '-' + c.day"
                @dragleave="hover = ''"
                @drop.prevent="drop($event, r.id, c.day)"
              >
                <small :title="clock(c.start) + ' – ' + clock(c.end)">{{
                  c.capacity ? hours(c.capacity - c.booked) + " free" : c.reason
                }}</small>
                <template v-for="o in c.items"
                  ><button
                    v-if="o.id"
                    class="booking"
                    :class="{ late: o.planned_day > o.due }"
                    draggable="true"
                    @dragstart="$event.dataTransfer.setData('text/plain', o.id)"
                    @dragend="hover = ''"
                    @click="schedule(o)"
                  >
                    <small
                      >{{ clock(o.start_minute) }} ·
                      {{ hours(o.duration) }}</small
                    >{{ o.name }}
                  </button>
                  <small
                    v-else-if="
                      o.start_minute < c.end &&
                      o.start_minute + o.duration > c.start
                    "
                    >Busy · {{ clock(o.start_minute) }}</small
                  ></template
                >
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <p class="hint">
        Drag an order onto an engineer’s day or select Schedule. Each crew
        member needs the full slot. Amber marks work after its due date.
      </p>
    </article>
    <article class="card lanes">
      <div class="bar">
        <h2>{{ scheduled ? "All bookings" : "Unscheduled work" }}</h2>
        <button
          class="outline"
          @click="
            scheduled = !scheduled;
            filter = '';
          "
        >
          {{
            scheduled
              ? "Show backlog"
              : "All bookings (" + reserved.length + ")"
          }}</button><input
          class="right"
          type="search"
          aria-label="Find work orders"
          placeholder="Find work orders"
          v-model="filter"
        />
      </div>
      <div
        v-for="o in visible"
        :key="o.id"
        :data-order="o.id"
        class="pending"
        draggable="true"
        @dragstart="$event.dataTransfer.setData('text/plain', o.id)"
        @dragend="hover = ''"
      >
        <GripVertical /><button @click="emit('open', o)">
          <span
            >{{ o.name
            }}<small
              >WO-{{ o.id }} · {{ name(o.assignee) }} ·
              {{ o.estimate ? o.estimate + "h" : "No estimate" }}</small
            ></span
          >
        </button>
        <button v-if="scheduled" @click="base = o.planned_day">
          {{ o.planned_day }} · {{ clock(o.start_minute) }}</button
        ><span class="right" :class="{ danger: o.due < today }"
          >Due {{ date(o.due) }}</span
        ><button class="outline" @click="schedule(o)">
          <CalendarClock />{{ scheduled ? "Reschedule" : "Schedule" }}
        </button>
      </div>
      <p class="hint" v-if="!visible.length">No matching work orders</p>
    </article>
    <div class="toast" v-if="notice">{{ notice }}</div>
    <div class="overlay" v-if="panel" @keydown.esc="panel = ''">
      <form
        class="dialog"
        role="dialog"
        aria-label="Schedule and availability"
        aria-modal="true"
        @submit.prevent="save()"
      >
        <div class="row">
          <h2>{{ panel === "book" ? "Schedule work" : "Availability" }}</h2>
          <button type="button" aria-label="Dismiss" @click="panel = ''">
            <X />
          </button>
        </div>
        <template v-if="target"
          ><h1>{{ target.name }}</h1>
          <p>
            WO-{{ target.id }} · Due {{ target.due }} · {{ target.priority }}
          </p>
          <button
            type="button"
            @click="
              panel = '';
              emit('open', target);
            "
          >
            Open work order →
          </button></template
        >
        <label
          >{{ panel === "book" ? "Lead engineer" : "Team member"
          }}<select required v-model="form.worker" @change="setWeek">
            <option v-for="r in grid" :value="r.id">{{ r.name }}</option>
          </select></label
        >
        <template v-if="panel === 'book'">
          <p v-if="crew.length">
            Additional crew ·
            {{
              crew
                .filter((id) => id !== form.worker)
                .map(name)
                .join(", ") || "None"
            }}
          </p>
          <label
            >Scheduled date<input type="date" v-model="form.day" required
          /></label>
          <div class="row">
            <label
              >Start ({{ p.settings.timezone }})<input
                type="time"
                :value="clock(form.start)"
                required
                @change="form.start = minute($event.target.value)" /></label
            ><label
              >Minutes<input
                type="number"
                min="1"
                max="1440"
                required
                v-model.number="form.minutes"
            /></label>
          </div>
          <p class="danger" v-if="form.day > target.due">
            This slot is after the deadline. The original due date will stay
            unchanged.
          </p>
          <h3>Available this week</h3>
          <small
            >Earliest shared slot per lead, ranked by deadline and current
            workload.</small
          >
          <button
            type="button"
            v-for="s in suggestions.slice(0, 3)"
            class="suggest"
            @click="choose(s)"
          >
            {{ s.name }} · {{ date(s.day) }} {{ clock(s.start)
            }}<small>{{ s.load }}% booked</small>
          </button>
          <p v-if="!suggestions.length">
            No matching slots in the displayed week.
          </p>
        </template>
        <template v-else>
          <label
            >Change<select v-model="form.mode">
              <option value="week">Weekly shift pattern</option>
              <option value="exception">Leave or shift override</option>
              <option value="reset">Restore regular shifts</option>
            </select></label
          >
          <template v-if="form.mode === 'week'">
            <small
              >Working days · Start and end in {{ p.settings.timezone }}</small
            >
            <div class="shift" v-for="(d, i) in form.week">
              <label
                ><input
                  type="checkbox"
                  :checked="!d.off"
                  @change="d.off = !d.off"
                />{{ weekNames[i] }}</label
              >
              <input
                type="time"
                :aria-label="weekNames[i] + ' start'"
                :disabled="d.off"
                :value="clock(d.start)"
                required
                @change="d.start = minute($event.target.value)"
              />
              <input
                type="time"
                :aria-label="weekNames[i] + ' end'"
                :disabled="d.off"
                :value="clock(d.end)"
                required
                @change="d.end = minute($event.target.value)"
              />
            </div>
          </template>
          <template v-else
            ><label
              >From<input type="date" required v-model="form.from" /></label
            ><label
              >Through<input type="date" required v-model="form.to"
            /></label>
            <template v-if="form.mode === 'exception'">
              <label
                >Reason<select v-model="form.reason">
                  <option
                    v-for="x in ['Leave', 'Training', 'Unavailable', 'Shift']"
                  >
                    {{ x }}
                  </option>
                </select></label
              >
              <div class="row" v-if="form.reason === 'Shift'">
                <label
                  >Start<input
                    type="time"
                    required
                    :value="clock(form.start)"
                    @change="form.start = minute($event.target.value)" /></label
                ><label
                  >End<input
                    type="time"
                    required
                    :value="clock(form.end)"
                    @change="form.end = minute($event.target.value)"
                /></label>
              </div> </template
          ></template>
          <small>Upcoming exceptions</small>
          <button
            type="button"
            v-for="s in model.shifts
              .filter(
                (x) =>
                  x.worker === form.worker &&
                  !x.slot.startsWith('w') &&
                  x.slot >= today,
              )
              .sort((a, b) => a.slot.localeCompare(b.slot))
              .slice(0, 7)"
            @click="
              form.mode = 'reset';
              form.from = s.slot;
              form.to = s.slot;
            "
          >
            {{ s.slot }} · {{ s.reason }} · Restore
          </button>
        </template>
        <p class="danger" role="alert" v-for="error in form.errors">
          {{ error }}
        </p>
        <div class="actions">
          <button
            type="button"
            v-if="target?.planned_day"
            class="outline"
            :disabled="form.processing"
            @click="save(true)"
          >
            Unschedule
          </button>
          <button class="primary" :disabled="form.processing">
            {{ panel === "book" ? "Save booking" : "Save availability" }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>
<style scoped>
.rp {
  display: grid;
  gap: 18px;
  grid-template-columns: minmax(0, 1fr);
}
.summary,
.bar,
.pending,
.shift,
.shift label {
  display: flex;
  align-items: center;
  gap: 12px;
}
.summary,
.bar,
.pending {
  padding: 15px 20px;
  flex-wrap: wrap;
}
.summary > div {
  flex: 1;
  border-left: 1px solid var(--line);
  padding-left: 18px;
  min-width: 100px;
}
.summary > div:first-child {
  border: 0;
  padding: 0;
}
.summary strong {
  display: block;
  font-size: 23px;
  margin-top: 5px;
}
.right {
  margin-left: auto;
}
.bar button {
  font-size: 12px;
}
table {
  table-layout: fixed;
  min-width: 920px;
}
td,
th {
  white-space: normal;
  padding: 10px 7px;
  vertical-align: top;
  border-right: 1px solid var(--line);
  font-size: 12px;
  text-align: left;
}
td:first-child,
th:first-child {
  width: 153px;
  padding-left: 15px;
  position: sticky;
  left: 0;
  background: var(--panel);
  z-index: 1;
}
td small {
  margin: 0 0 6px;
}
td button {
  font-size: 12px;
  text-align: left;
}
tbody tr {
  cursor: default;
}
.track {
  height: 4px;
  border-radius: 4px;
  background: var(--line);
}
.track div {
  height: 100%;
  background: #0db19e;
}
.current {
  background: #cdf5ec;
  color: #075e54;
}
.off {
  background: var(--bg);
}
.over {
  box-shadow: inset 0 0 0 2px var(--accent);
}
.booking {
  display: block;
  background: #0d94881a;
  color: var(--accent);
  width: 100%;
  overflow-wrap: anywhere;
  margin-top: 5px;
  padding: 7px;
  border-radius: 6px;
  border-left: 3px solid #14b8a6;
  cursor: grab;
}
.booking.late {
  border-color: #f59e0b;
  background: #f59e0b16;
}
.hint {
  padding: 12px 18px;
  border-top: 1px solid var(--line);
  font-size: 12px;
  margin: 0;
}
.pending {
  border-top: 1px solid var(--line);
  cursor: grab;
  padding-block: 8px;
  font-size: 12px;
}
.pending > svg {
  color: var(--sub);
}
.pending button span {
  text-align: left;
  font-size: 13px;
}
.shift {
  margin: 8px 0;
  justify-content: space-between;
}
.shift label {
  margin: 0;
  width: 68px;
}
.shift input {
  padding: 6px;
}
.row label {
  min-width: 0;
  flex: 1;
  margin: 0;
}
.suggest {
  width: 100%;
  justify-content: space-between;
  font-size: 12px;
  padding: 10px 0;
  border-bottom: 1px solid var(--line);
}
@media (max-width: 600px) {
  .summary,
  .bar,
  .pending {
    padding: 12px;
    gap: 8px;
  }
  .shift {
    gap: 3px;
  }
  .shift input {
    max-width: 96px;
  }
  .pending button span {
    width: 180px;
  }
  .right {
    margin-left: 0;
  }
  .summary > div {
    min-width: 75px;
    padding-left: 8px;
  }
  .bar input {
    width: 100%;
  }
}
</style>
