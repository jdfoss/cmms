<script setup>
import { computed, ref } from "vue";
import { router } from "@inertiajs/vue3";
const { p } = defineProps(["p"]);
const generating = ref(false),
  message = ref(""),
  open = ref(false);
function generate() {
  generating.value = true;
  router.post(
    "/generate/" + p.site,
    {},
    {
      preserveScroll: true,
      onFinish: () => (generating.value = false),
      onSuccess: (page) => (message.value = page.props.flash),
    },
  );
}
const months = computed(() => {
  const first = new Date(p.today.slice(0, 7) + "-01T00:00:00Z");
  const buckets = Array.from({ length: 12 }, (_, i) => {
    const date = new Date(
      Date.UTC(first.getUTCFullYear(), first.getUTCMonth() + i, 1),
    );
    return {
      name: date.toLocaleDateString("en-GB", {
        month: "short",
        year: "2-digit",
        timeZone: "UTC",
      }),
      key: date.toISOString().slice(0, 7),
      n: 0,
      hours: 0,
    };
  });
  function count(key, hours) {
    const bucket = buckets.find((m) => m.key === key.slice(0, 7));
    if (bucket && key >= p.today) {
      bucket.n++;
      bucket.hours += Number(hours || 0);
    }
  }
  for (const o of p.tables.planned) {
    const bucket = buckets.find((x) => x.key === o.month);
    if (bucket) {
      bucket.n += Number(o.n);
      bucket.hours += Number(o.hours || 0);
    }
  }
  for (const plan of p.tables.plans) {
    if (plan.status !== "Active") continue;
    if (
      plan.cadence === "Floating" &&
      p.tables.planned.some((o) => o.plan_id === plan.id)
    )
      continue;
    const estimate = p.tables.procedures.find(
      (t) => t.id === plan.procedure_id,
    )?.estimate;
    const due = new Date(plan.due);
    const anchor = plan.anchor_day || due.getUTCDate();
    for (
      let i = 0;
      i < 10000 && due.toISOString().slice(0, 7) <= buckets.at(-1).key;
      i++
    ) {
      const d = due.toISOString().slice(0, 10);
      count(d, estimate);
      if (plan.cadence === "Floating") break;
      if (plan.interval_unit === "Days")
        due.setUTCDate(due.getUTCDate() + plan.frequency);
      else {
        due.setUTCMonth(due.getUTCMonth() + plan.frequency + 1, 0);
        due.setUTCDate(Math.min(anchor, due.getUTCDate()));
      }
    }
  }
  return buckets;
});
</script>
<template>
  <article class="card forecast">
    <div class="row">
      <button @click="open = !open">
        {{ open ? "Hide" : "Show" }} 12-month forecast</button
      ><span role="status">{{ message }}</span
      ><button class="outline" :disabled="generating" @click="generate">
        Generate due work
      </button>
    </div>
    <template v-if="open"
      ><div class="months">
        <div v-for="m in months">
          <small>{{ m.name }}</small><strong>{{ m.n }}</strong
          ><small>{{ m.hours.toFixed(1) }} h</small>
        </div>
      </div>
      <p>
        Upcoming jobs from today with estimated hours. Floating schedules
        include only the next known occurrence. Meter triggers are excluded.
      </p></template
    >
  </article>
</template>
<style scoped>
.forecast {
  padding: 14px 20px;
  margin-bottom: 14px;
}
.months {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(65px, 1fr));
  gap: 4px;
  margin: 12px 0;
}
.months div {
  padding: 10px 3px;
  text-align: center;
  background: var(--bg);
  border-radius: 6px;
}
.months strong {
  display: block;
  margin: 5px;
  font-size: 20px;
  color: var(--accent);
}
.row {
  flex-wrap: wrap;
}
</style>
