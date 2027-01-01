<script setup>
import { computed, ref } from "vue";
import {
  ArrowUpRight,
  Boxes,
  CalendarClock,
  ClipboardList,
  TriangleAlert,
} from "lucide-vue-next";
const { p } = defineProps(["p"]);
defineEmits(["go"]);
const days = ref(7);
const stats = computed(() => [
  [
    "Open work orders",
    p.summary.active,
    ClipboardList,
    "teal",
    "orders",
    "Active",
  ],
  ["Overdue", p.summary.late, TriangleAlert, "red", "orders", "Overdue"],
  [
    "PPM schedules",
    p.tables.plans.filter((x) => x.status === "Active").length,
    CalendarClock,
    "violet",
    "plans",
    "Active",
  ],
  [
    "Operational assets",
    p.inventory?.operational,
    Boxes,
    "blue",
    "assets",
    "Operational",
  ],
]);
const date = (d) =>
  new Date(d + "T12:00:00Z").toLocaleDateString("en-GB", {
    day: "numeric",
    month: "short",
    timeZone: "UTC",
  });
const trend = computed(() =>
  Array.from({ length: days.value }, (_, i) => {
    const d = new Date(p.today);
    d.setUTCDate(d.getUTCDate() + i - days.value + 1);
    const key = d.toISOString().slice(0, 10);
    return {
      key,
      values: ["created_at", "completed_at"].map((k) => p.summary[k][key] || 0),
    };
  }),
);
const max = computed(() =>
  Math.max(
    4,
    Math.ceil(Math.max(...trend.value.flatMap((x) => x.values)) / 4) * 4,
  ),
);
const status = computed(() =>
  ["Open", "In progress", "On hold"].map((v, i) => ({
    name: v,
    n: p.summary.states[v] || 0,
    color: ["#14b8a6", "#547dec", "#f5b444"][i],
  })),
);
const ring = computed(() => {
  let a = 0;
  return p.summary.active
    ? "conic-gradient(" +
        status.value
          .map(
            (x) =>
              x.color +
              " " +
              a +
              "% " +
              (a += (100 * x.n) / p.summary.active) +
              "%",
          )
          .join(",") +
        ")"
    : "#dae2ea";
});
</script>
<template>
  <div class="stats">
    <button
      v-for="[text, n, icon, c, t, f] in stats"
      class="card"
      @click="$emit('go', t, f)"
    >
      <i :class="c"><component :is="icon" /></i>
      <div>
        {{ text }}<strong>{{ n }}</strong>
      </div>
      <ArrowUpRight />
    </button>
  </div>
  <div class="graphs">
    <article class="card">
      <div class="row">
        <h2>Work order activity</h2>
        <select aria-label="Chart period" v-model.number="days">
          <option :value="7">Last 7 days</option>
          <option :value="14">Last 14 days</option>
        </select>
      </div>
      <div class="legend">
        <span><i />Created</span
        ><span><i style="background: #14b8a6" />Completed</span>
      </div>
      <div class="chart">
        <div
          v-for="n in 5"
          class="gridline"
          :style="{ top: (n - 1) * 25 + '%' }"
        >
          <small>{{ (max * (5 - n)) / 4 }}</small>
        </div>
        <div
          v-for="d in trend"
          class="bars"
          :title="date(d.key) + ' · ' + d.values.join(' / ')"
        >
          <i
            v-for="v in d.values"
            :style="{ height: (v / max) * 100 + '%' }"
          ></i
          ><small>{{ days === 7 ? date(d.key) : d.key.slice(-2) }}</small>
        </div>
      </div>
    </article>
    <article class="card">
      <h2>Work order status</h2>
      <div class="donut">
        <div class="ring" :style="{ background: ring }">
          <div>
            <strong>{{ p.summary.active }}</strong>Active
          </div>
        </div>
        <div class="legend">
          <button v-for="s in status" @click="$emit('go', 'orders', s.name)">
            <i :style="{ background: s.color }" />{{ s.name }}<b>{{ s.n }}</b>
          </button>
        </div>
      </div>
    </article>
  </div>
</template>
