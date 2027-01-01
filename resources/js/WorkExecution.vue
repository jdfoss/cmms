<script setup>
import { localTime } from "./planning";
import { removeUpload } from "./remove";
import { clock } from "./planning";
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
import {
  Paperclip,
  Printer,
  Timer,
  ClipboardCheck,
  Package,
  MessageSquare,
  Users,
  FileText,
} from "lucide-vue-next";
const { p, job, manager } = defineProps(["p", "job", "manager"]);
const emit = defineEmits(["saved", "follow", "open"]);
const current = ref("Job sheet");
const when = (value) =>
  localTime(value, p.settings.timezone).replace("T", " ") +
  " " +
  p.settings.timezone;
const f = useForm({
  file: null,
  caption: "",
  name: "",
  item: null,
  done: false,
  member: "",
  minutes: "",
  previous: null,
  reason: "",
  part: "",
  units: 1,
  body: "",
});
const tabs = {
  "Job sheet": FileText,
  Checklist: ClipboardCheck,
  Labour: Timer,
  Team: Users,
  Files: Paperclip,
  Materials: Package,
  Notes: MessageSquare,
};
const related = (k) =>
  p.tables["order_" + k].filter((r) => r.order_id === job.id);
const label = (id) =>
  p.tables.users.find((u) => u.id === id)?.name || "Unassigned";
const running = computed(() =>
  related("time").find((t) => t.user_id === p.user.id && t.minutes == null),
);
const members = computed(() => related("team").map((m) => m.user_id));
const available = computed(() =>
  p.tables.users.filter(
    (u) =>
      u.id !== job.assignee &&
      !members.value.includes(u.id) &&
      u.role !== "Requester" &&
      u.active !== false,
  ),
);
const children = computed(() =>
  p.tables.orders.filter((o) => o.follow_up_of === job.id),
);
function save(action, fields = {}) {
  Object.assign(f, fields);
  f.post("/execution/" + p.site + "/" + job.id + "/" + action, {
    preserveScroll: true,
    onSuccess: () => {
      f.reset();
      emit("saved");
    },
  });
}
function print() {
  window.print();
}
</script>
<template>
  <div class="execution">
    <div class="row">
      <span class="pill teal">{{ job.status }}</span><strong
        >{{ job.priority }} · Due {{ job.due }}</strong
      >
      <button class="outline" @click="print"><Printer />Print sheet</button>
    </div>
    <div class="tabs">
      <button
        v-for="(icon, t) in tabs"
        :class="{ current: current === t }"
        @click="
          current = t;
          f.clearErrors();
        "
      >
        <component :is="icon" />{{ t }}
      </button>
    </div>
    <p class="danger" v-for="error in f.errors">{{ error }}</p>
    <div class="sheet" v-show="current === 'Job sheet'">
      <h2 class="print-only">WO-{{ job.id }} · {{ job.name }}</h2>
      <dl>
        <dt>Asset</dt>
        <dd>
          {{ p.tables.assets.find((a) => a.id === job.asset_id)?.name || "—" }}
        </dd>
        <dt>Assigned to</dt>
        <dd>
          {{ label(job.assignee)
          }}<span v-for="id in members"> · {{ label(id) }}</span>
        </dd>
        <template v-if="job.procedure_revision"
          ><dt>Procedure revision</dt>
          <dd>{{ job.procedure_revision }}</dd></template
        >
        <template v-if="job.trigger_id"
          ><dt>Source</dt>
          <dd>
            Meter trigger {{ job.trigger_id }} · reading {{ job.reading_id }}
          </dd></template
        >
        <template
          v-for="permit in p.tables.permits.filter(
            (r) => r.order_id === job.id && r.status !== 'Superseded',
          )"
          ><dt>Permit #{{ permit.id }}</dt>
          <dd>{{ permit.status }} · valid through {{ permit.valid_until }}</dd>
          <dt>Hazards</dt>
          <dd>{{ permit.hazards }}</dd>
          <dt>Controls</dt>
          <dd>{{ permit.controls }}</dd>
          <dt>Isolation</dt>
          <dd>{{ permit.isolation }}</dd>
          <dt>PPE</dt>
          <dd>{{ permit.ppe }}</dd></template
        >
        <dt v-if="manager">Cost so far</dt>
        <dd v-if="manager">
          {{ p.settings.currency }}
          {{
            Number(
              p.tables.costs.find((c) => c.id === job.id)?.total || 0,
            ).toFixed(2)
          }}
        </dd>
        <dt>Work type</dt>
        <dd>{{ job.kind }}</dd>
        <template v-if="job.planned_day"
          ><dt>Scheduled</dt>
          <dd>
            {{ job.planned_day }} · {{ clock(job.start_minute) }} –
            {{ clock(job.start_minute + job.duration) }}
            {{ p.settings.timezone }}
          </dd></template
        >
        <dt>Due</dt>
        <dd>{{ job.due }} · {{ job.priority }}</dd>
        <dt>Estimated hours</dt>
        <dd>{{ job.estimate || "—" }}</dd>
        <dt>Instructions</dt>
        <dd>{{ job.notes || "—" }}</dd>
        <template v-for="r in related('tasks')"
          ><dt>{{ r.done_by ? "✓ Done" : "□ To do" }}</dt>
          <dd>{{ r.name }}</dd></template
        >
        <template v-if="job.completed_at"
          ><dt>Completed</dt>
          <dd>{{ when(job.completed_at) }}</dd>
          <dt v-if="job.completed_by">Completed by</dt>
          <dd v-if="job.completed_by">{{ label(job.completed_by) }}</dd>
          <dt v-if="job.closed_by">Verified by</dt>
          <dd v-if="job.closed_by">
            {{ label(job.closed_by) }} · {{ when(job.closed_at) }}
          </dd>
          <dt>Work performed</dt>
          <dd>{{ job.resolution }}</dd>
          <dt>Failure mode</dt>
          <dd>{{ job.failure_mode || "—" }}</dd>
          <dt>Root cause</dt>
          <dd>{{ job.root_cause || "—" }}</dd>
          <dt>Total hours</dt>
          <dd>{{ job.hours }}</dd>
          <template v-if="manager"
            ><dt>Cost excluding stock</dt>
            <dd>
              {{ p.settings.currency }} {{ job.cost || "0.00" }}
            </dd></template
          ></template
        >
      </dl>
      <p class="print-only">
        Engineer signature _____________________ Date ____________
      </p>
    </div>
    <template v-if="current === 'Checklist'">
      <p v-if="!related('tasks').length">No checklist items yet.</p>
      <div class="entry" v-for="task in related('tasks')">
        <div>
          {{ task.name
          }}<small v-if="task.done_by"
            >{{ label(task.done_by) }} · {{ task.done_at.slice(0, 16) }}</small
          >
        </div>
        <button
          class="outline"
          v-if="!job.completed_at && job.status !== 'Cancelled'"
          :disabled="
            f.processing ||
            job.status !== 'In progress' ||
            p.tables.permits.some(
              (x) =>
                x.order_id === job.id &&
                x.status !== 'Superseded' &&
                (x.status !== 'Issued' || x.valid_until < p.today),
            )
          "
          @click="save('tick', { item: task.id, done: !task.done_by })"
        >
          {{ task.done_by ? "Undo" : "Mark done" }}
        </button>
      </div>
      <form
        v-if="manager && !job.completed_at && job.status !== 'Cancelled'"
        @submit.prevent="save('task')"
      >
        <input v-model="f.name" required placeholder="Required task" /><button
          class="primary"
          :disabled="f.processing"
        >
          Add task
        </button>
      </form>
    </template>
    <template v-if="current === 'Team'">
      <div class="entry">{{ label(job.assignee) }}<small>Lead</small></div>
      <div class="entry" v-for="id in members">
        {{ label(id)
        }}<button
          v-if="manager && !job.completed_at && job.status !== 'Cancelled'"
          @click="save('remove', { member: id })"
        >
          Remove
        </button>
      </div>
      <form
        v-if="manager && !job.completed_at && job.status !== 'Cancelled'"
        @submit.prevent="save('add')"
      >
        <select v-search v-model="f.member" required aria-label="Team member">
          <option value="">Choose team member</option>
          <option v-for="u in available" :value="u.id">
            {{ u.name }}
          </option></select
        ><button class="primary" :disabled="f.processing">Assign</button>
      </form>
    </template>
    <template v-if="current === 'Labour'">
      <div class="entry" v-for="r in related('time')">
        <span
          >{{ label(r.user_id) }}<small>{{ when(r.created_at) }}</small></span
        ><strong>{{
          r.minutes == null ? "Running" : r.minutes + " min"
        }}</strong>
        <button
          v-if="
            manager &&
            r.minutes != null &&
            !job.completed_at &&
            job.status !== 'Cancelled'
          "
          @click="
            f.item = r.id;
            f.minutes = r.minutes;
            f.previous = r.minutes;
          "
        >
          Correct time
        </button>
      </div>
      <form v-if="f.previous != null" @submit.prevent="save('correct')">
        <label
          >Correct minutes<input
            required
            type="number"
            min="0"
            v-model="f.minutes" /></label
        ><label>Reason<input required v-model="f.reason" /></label
        ><button class="primary">Save correction</button
        ><button type="button" @click="f.reset()">Cancel</button>
      </form>
      <p>
        Total logged ·
        {{ related("time").reduce((s, r) => s + Number(r.minutes), 0) }} minutes
      </p>
      <template v-if="!job.completed_at && job.status !== 'Cancelled'">
        <button
          v-if="job.status === 'In progress'"
          class="outline"
          :disabled="f.processing"
          @click="save(running ? 'stop' : 'start')"
        >
          <Timer />{{ running ? "Stop timer" : "Start timer" }}
        </button>
        <p v-else>Start or resume the order to use the timer.</p>
        <form v-if="f.previous == null" @submit.prevent="save('manual')">
          <input
            type="number"
            placeholder="Minutes"
            required
            min="1"
            max="1440"
            v-model="f.minutes"
          /><button class="primary" :disabled="f.processing">Log time</button>
        </form>
      </template>
    </template>
    <template v-if="current === 'Materials'">
      <div
        class="entry"
        v-for="r in p.tables.movements.filter((m) => m.job_id === job.id)"
      >
        {{ p.tables.parts.find((s) => s.id === r.part_id)?.name
        }}<b
          >{{ r.amount < 0 ? "Issued" : "Returned" }} ·
          {{ Math.abs(r.amount) }}</b
        >
      </div>
      <form
        v-if="!job.completed_at && job.status !== 'Cancelled'"
        @submit.prevent="save('issue')"
      >
        <select
          v-search="
            p.pages.large?.parts
              ? { type: 'parts', site: p.site, items: p.tables.parts }
              : null
          "
          v-model="f.part"
          required
          aria-label="Stock item"
        >
          <option value="">Choose part</option>
          <option v-for="r in p.tables.parts" :value="r.id">
            {{ r.name }} · {{ r.available }} available ·
            {{ r.reserved }} reserved
          </option></select
        ><input
          type="number"
          min="1"
          v-model="f.units"
          required
          aria-label="Units"
        /><button class="primary" :disabled="f.processing">Issue stock</button>
      </form>
    </template>
    <template v-if="current === 'Files'">
      <template v-if="manager"
        ><button
          v-for="r in related('files')"
          @click="removeUpload('order_files', r.id)"
        >
          Delete {{ r.caption }}
        </button></template
      >
      <a
        v-for="photo in related('files').filter((x) => x.preview)"
        :href="'/image/order_files/' + photo.id"
        target="_blank"
        rel="noopener"
        ><img
          class="preview-photo"
          :alt="photo.caption"
          :src="'/image/order_files/' + photo.id"
      /></a>
      <a
        v-for="r in related('files')"
        class="entry"
        :href="'/order-file/' + r.id"
        >{{ r.caption
        }}<small
          >{{ label(r.user_id) }} · {{ r.created_at.slice(0, 16) }}</small
        ></a
      >
      <form
        v-if="!job.completed_at && job.status !== 'Cancelled'"
        @submit.prevent="save('file')"
      >
        <input
          type="file"
          required
          @change="f.file = $event.target.files[0]"
          :key="related('files').length"
          aria-label="Job file"
        /><input
          placeholder="File description"
          v-model="f.caption"
          required
        /><button class="primary" :disabled="f.processing">Upload file</button>
      </form>
    </template>
    <template v-if="current === 'Notes'">
      <div class="entry" v-for="r in related('notes')">
        <div>
          <small>{{ label(r.user_id) }} · {{ when(r.created_at) }}</small
          >{{ r.body }}
        </div>
      </div>
      <form
        v-if="!job.completed_at && job.status !== 'Cancelled'"
        @submit.prevent="save('note')"
      >
        <textarea placeholder="Work update" v-model="f.body" required /><button
          class="primary"
          :disabled="f.processing"
        >
          Add note
        </button>
      </form>
    </template>
    <div class="buttons">
      <button
        v-if="
          job.follow_up_of &&
          p.tables.orders.some((o) => o.id === job.follow_up_of)
        "
        @click="emit('open', job.follow_up_of)"
      >
        From WO-{{ job.follow_up_of }}
      </button>
      <button v-for="o in children" @click="emit('open', o.id)">
        WO-{{ o.id }} · {{ o.name }}
      </button>
      <button @click="emit('follow')">+ Follow-up work order</button>
    </div>
  </div>
</template>
<style>
.execution form {
  display: flex;
  align-items: center;
  gap: 9px;
  margin: 14px 0;
  flex-wrap: wrap;
}
.execution form :is(input, textarea, select) {
  flex: 1;
  min-width: 100px;
}
.execution .row {
  flex-wrap: wrap;
}
.execution .entry {
  white-space: pre-line;
}
.print-only {
  display: none;
}
@media print {
  .sheet,
  .sheet * {
    visibility: visible;
  }
  .sheet {
    display: block !important;
    position: fixed;
    inset: 0;
    background: white;
    color: #102337;
    text-align: left;
  }
  .print-only {
    display: block;
  }
  .sheet dt {
    color: #444;
  }
}
</style>
