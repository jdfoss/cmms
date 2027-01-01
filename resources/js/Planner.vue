<script setup>
import { clock } from "./planning";
import { ref, computed } from "vue";
import { ChevronLeft, ChevronRight } from "lucide-vue-next";
const p = defineProps(["week", "orders", "today", "board", "zone", "users"]);
import { shiftDate } from "./planning";
defineEmits(["open", "week"]);
const offset = ref(0);
const days = computed(() =>
  Array.from({ length: 7 }, (_, i) => {
    const d = new Date(p.week || p.today);
    d.setUTCDate(
      d.getUTCDate() + i - ((d.getUTCDay() + 6) % 7) + offset.value * 7,
    );
    const date = d.toISOString().slice(0, 10);
    return {
      name: d.toLocaleDateString("en-GB", {
        weekday: "short",
        day: "numeric",
        month: "short",
        timeZone: "UTC",
      }),
      date,
      items: p.orders.filter((o) => (o.planned_day || o.due) === date),
    };
  }),
);
const lanes = computed(() =>
  ["Open", "In progress", "On hold"].map((name) => ({
    name,
    items: p.orders.filter((o) => o.status === name),
  })),
);
</script>
<template>
  <article class="card planner">
    <div v-if="!board" class="row">
      <button class="outline" @click="$emit('week', shiftDate(week, -7))">
        <ChevronLeft />Previous
      </button>
      <button @click="$emit('week', today)">This week</button>
      <button class="outline" @click="$emit('week', shiftDate(week, 7))">
        Next<ChevronRight />
      </button>
    </div>
    <div class="lanes">
      <div v-for="d in board ? lanes : days" :key="d.name">
        <h3 :class="{ teal: d.date === today }">
          {{ d.name }} · {{ d.items.length }}
        </h3>
        <button v-for="o in d.items" @click="$emit('open', o)">
          <small :class="{ danger: o.due < today }"
            ><strong
              :class="{ danger: ['Emergency', 'High'].includes(o.priority) }"
              >{{ o.priority }}</strong
            >
            · WO-{{ o.id }} ·
            {{
              o.planned_day
                ? clock(o.start_minute) + " " + zone
                : "Due " + o.due
            }}</small
          >{{ o.name
          }}<small>{{
            users.find((x) => x.id === o.assignee)?.name || "Unassigned"
          }}</small>
        </button>
      </div>
    </div>
  </article>
</template>
<style scoped>
.planner {
  padding: 16px;
}
.lanes {
  display: flex;
  overflow: auto;
  margin-top: 14px;
  gap: 6px;
}
.lanes > div {
  flex: 1;
  min-width: 125px;
  background: var(--bg);
  border-radius: 9px;
  min-height: 270px;
}
h3 {
  font-size: 12px;
  padding: 12px 6px;
  margin: 0;
  text-align: center;
}
.lanes button {
  display: grid;
  font-size: 13px;
  text-align: left;
  border-radius: 7px;
  background: var(--panel);
  margin: 6px;
  padding: 9px;
  width: calc(100% - 12px);
  border-left: 3px solid #12b8a5;
  overflow-wrap: anywhere;
}
</style>
