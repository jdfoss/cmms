<script setup>
import { computed, ref, watch } from "vue";
import { useForm } from "@inertiajs/vue3";
import { shiftDate } from "./planning";

const props = defineProps(["p"]);
const emit = defineEmits(["export", "open"]);
const f = useForm({
  date_from: shiftDate(props.p.today, -29),
  date_to: props.p.today,
  asset_id: "",
  name: "",
  remove: null,
});
const period = ref(null),
  problem = ref(""),
  batch = ref(1);
function url(n) {
  return (
    "/performance/" +
    props.p.site +
    "?" +
    new URLSearchParams({
      from: f.date_from,
      to: f.date_to,
      asset: f.asset_id || "",
      batch: n,
    })
  );
}
watch(
  [() => f.date_from, () => f.date_to, () => f.asset_id],
  () => (batch.value = 1),
);
watch(
  () => url(batch.value),
  async (path, _, cleanup) => {
    const controller = new AbortController();
    cleanup(() => controller.abort());
    period.value = null;
    problem.value = "";
    if (
      !f.date_from ||
      !f.date_to ||
      f.date_from > f.date_to ||
      f.date_to > props.p.today
    ) {
      problem.value = "Choose a valid period through today.";
      return;
    }
    try {
      const r = await fetch(path, {
        signal: controller.signal,
        headers: { Accept: "application/json" },
      });
      if (r.ok) period.value = await r.json();
      else problem.value = "The report could not be loaded. Reload the page.";
    } catch (e) {
      if (!controller.signal.aborted)
        problem.value = "The report could not be loaded. Check the connection.";
    }
  },
  { immediate: true },
);
const data = computed(() => {
  const result = period.value;
  if (!result) return null;
  const { stats, ppm, scheduled, open, cost, list, months } = result;
  const outage = result.outage;
  const uptime = Math.max(0, outage.required - outage.hours);
  const ratio = (n, d) =>
    Number(d) ? ((100 * Number(n || 0)) / d).toFixed(1) + "%" : "—";
  const hours = (x) => Number(x).toFixed(2) + " h";
  const totals = [
    ["Jobs completed", stats.n],
    ["PPM on time", ratio(ppm.good, ppm.n)],
    ["Schedule adherence", ratio(scheduled.good, scheduled.n)],
    ["Preventative hours", ratio(stats.pm, stats.hours)],
    ["Availability", ratio(uptime, outage.required)],
    ["Unplanned stops", outage.failures],
    [
      "MTBF estimate",
      Number(outage.failures) ? hours(uptime / outage.failures) : "—",
    ],
    ["Downtime", hours(outage.hours)],
    [
      "Average reactive labour",
      stats.reactive_labour == null ? "—" : hours(stats.reactive_labour),
    ],
    ["Labour", hours(stats.hours)],
    ["Open now", open.n],
    ["Backlog now", hours(open.hours)],
  ];
  if (cost != null)
    totals.push([
      "Completed job costs",
      props.p.settings.currency + " " + Number(cost).toFixed(2),
    ]);
  return { totals, loss: outage.ranked, months, done: list.data };
});
function save(id = null) {
  f.remove = id;
  f.post("/reports/" + props.p.site, {
    preserveScroll: true,
    onSuccess: () => {
      f.remove = null;
      if (id) f.name = "";
    },
  });
}
function choose(x) {
  f.date_from = x.date_from;
  f.date_to = x.date_to;
  f.asset_id = x.asset_id || "";
  f.name = x.name;
}
const print = () => window.print();
const assetName = (id) =>
  props.p.tables.assets.find((a) => a.id === id)?.name || "All equipment";
function download() {
  emit("export", [
    ["From", "Through", "Equipment"],
    [f.date_from, f.date_to, assetName(f.asset_id)],
    ...data.value.totals,
    ["Month", "Completed"],
    ...data.value.months,
  ]);
}
</script>
<template>
  <article class="card module intelligence">
    <div class="row">
      <h2>Maintenance performance</h2>
      <a
        class="outline"
        v-if="data"
        :href="
          '/download/' +
          p.site +
          '/orders?view=reports&from=' +
          f.date_from +
          '&to=' +
          f.date_to +
          '&equipment=' +
          f.asset_id
        "
        >Completed orders CSV</a
      >
      <button class="outline" :disabled="!data" @click="download">
        Export period</button
      ><button class="outline" :disabled="!data" @click="print">
        Print report
      </button>
    </div>
    <div class="fields">
      <label>From<input type="date" v-model="f.date_from" /></label
      ><label
        >Through<input type="date" :max="p.today" v-model="f.date_to"
      /></label>
      <label
        >Equipment<select
          v-search="
            p.pages.large?.assets
              ? { type: 'assets', site: p.site, items: p.tables.assets }
              : null
          "
          v-model="f.asset_id"
        >
          <option value="">All equipment</option>
          <option v-for="a in p.tables.assets" :value="a.id">
            {{ a.name }}
          </option>
        </select></label
      >
      <label
        >View name<input
          v-model="f.name"
          maxlength="80"
          placeholder="Monthly review"
      /></label>
      <button
        class="primary"
        :disabled="!f.name || !data || f.processing"
        @click="save()"
      >
        Save view
      </button>
    </div>
    <div class="fields">
      <span v-for="x in p.tables.filters"
        ><button @click="choose(x)">{{ x.name }}</button
        ><button :aria-label="'Delete ' + x.name" @click="save(x.id)">
          ×
        </button></span
      >
    </div>
    <p class="danger" v-for="e in f.errors">{{ e }}</p>
    <p v-if="problem" class="danger">{{ problem }}</p>
    <p v-else-if="!data">Loading report…</p>
    <template v-else>
      <p>
        {{ assetName(f.asset_id) }} · {{ f.date_from }} – {{ f.date_to }}
        {{ p.settings.timezone }} ·
        {{
          p.user.role === "Engineer"
            ? "Assigned work and site outages"
            : "Site work and outages"
        }}
      </p>
      <div class="measures">
        <div v-for="[k, v] in data.totals">
          <small>{{ k }}</small><strong>{{ v }}</strong>
        </div>
      </div>
      <p>
        Availability assumes continuous operation while in service. MTBF uses
        merged unplanned stops. Average reactive labour is a job effort
        estimate. A dash indicates insufficient data.
      </p>
      <h3>Completions by month</h3>
      <div class="bar" v-for="[month, n] in data.months">
        <span>{{ month }}</span><meter
          :max="Math.max(...data.months.map((x) => x[1]))"
          :value="n"
        /><b>{{ n }}</b>
      </div>
      <p v-if="!data.done.length">No jobs completed in this period.</p>
      <h3 v-if="data.loss.length">Highest downtime</h3>
      <button
        class="bar"
        v-for="x in data.loss.slice(0, 5)"
        @click="f.asset_id = x.id"
      >
        <span>{{ assetName(x.id) }}</span><meter
          :max="data.loss[0].hours"
          :value="x.hours"
        /><b>{{ x.hours.toFixed(1) }}h</b>
      </button>
      <details v-if="data.done.length" :open="batch > 1">
        <summary>Completed orders · {{ period.list.total }}</summary>
        <button v-if="batch > 1" @click="batch--">Previous results</button>
        <button v-if="batch < period.list.last_page" @click="batch++">
          More results
        </button>
        <button
          class="link"
          v-for="o in data.done"
          @click="emit('open', 'orders', o)"
        >
          WO-{{ o.id }} · {{ o.name }}
        </button>
      </details>
    </template>
  </article>
</template>
<style scoped>
.measures {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(145px, 1fr));
  gap: 10px;
}
.measures div {
  padding: 14px;
  background: var(--bg);
  border-radius: 8px;
}
.measures strong {
  display: block;
  font-size: 21px;
  margin-top: 6px;
}
.bar {
  display: grid;
  grid-template-columns: 32% 1fr 60px;
  gap: 12px;
  text-align: left;
  width: 100%;
  align-items: center;
  font-size: 13px;
  margin: 8px 0;
}
.bar meter {
  width: 100%;
  accent-color: #0d9488;
}
.link {
  display: block;
  padding: 8px;
}
@media print {
  .fields,
  button.outline,
  details {
    display: none;
  }
  :global(body:has(.intelligence) aside),
  :global(body:has(.intelligence) header),
  .intelligence ~ * {
    display: none !important;
  }
  :global(body:has(.intelligence) main) {
    margin: 0 !important;
    width: 100% !important;
  }
}
</style>
