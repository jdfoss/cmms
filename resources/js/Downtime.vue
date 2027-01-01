<script setup>
import { computed, ref, watch } from "vue";

import { shiftDate } from "./planning";
const props = defineProps(["p"]);
const emit = defineEmits(["filter"]);
const from = ref(""),
  to = ref(""),
  asset = ref(""),
  kind = ref(""),
  cause = ref("");
const start = computed(() => (from.value ? Date.parse(from.value) : -Infinity)),
  end = computed(() => (to.value ? Date.parse(to.value) + 86400000 : Infinity));
const totals = computed(
  () =>
    props.p.pages.loss || {
      count: 0,
      hours: 0,
      overlap: 0,
      ranked: [],
      affected: 0,
    },
);
watch([from, to, asset, kind, cause], () => {
  if (start.value < end.value)
    emit("filter", {
      since: from.value,
      through: to.value,
      lossAsset: asset.value,
      classification: kind.value,
      cause: cause.value,
    });
});
function reset() {
  from.value = to.value = kind.value = cause.value = asset.value = "";
}
</script>
<template>
  <article class="card loss">
    <div class="row">
      <h2>Downtime analysis</h2>
      <button
        @click="
          from = shiftDate(p.today, -29);
          to = p.today;
        "
      >
        Last 30 days</button
      ><button @click="reset">Reset</button>
    </div>
    <div class="filters">
      <label>From<input type="date" v-model="from" /></label>
      <label>Through<input type="date" v-model="to" /></label>
      <label
        >Equipment<select
          v-search="
            p.pages.large?.assets
              ? { type: 'assets', site: p.site, items: p.tables.assets }
              : null
          "
          v-model="asset"
        >
          <option value="">All assets</option>
          <option v-for="a in p.tables.assets" :value="a.id">
            {{ a.name }}
          </option>
        </select></label
      >
      <label
        >Classification<select v-model="kind">
          <option value="">All events</option>
          <option v-for="k in p.options.classification.split(',')">
            {{ k }}
          </option>
        </select></label
      >
      <label
        >Cause<select v-model="cause">
          <option value="">All causes</option>
          <option v-for="k in p.options.cause.split(',')">{{ k }}</option>
        </select></label
      >
    </div>
    <p v-if="start >= end" class="danger">
      The end date must be on or after the start date.
    </p>
    <div v-else class="totals">
      <div>
        <small>Asset hours lost</small
        ><strong>{{ totals.hours.toFixed(2) }}</strong>
      </div>
      <div>
        <small>Events</small><strong>{{ totals.count }}</strong>
      </div>
      <div>
        <small>Assets affected</small><strong>{{ totals.affected }}</strong>
      </div>
      <div>
        <small>Overlap excluded</small
        ><strong>{{ totals.overlap.toFixed(2) }}h</strong>
      </div>
    </div>
    <button
      class="rank"
      v-for="r in totals.ranked.slice(0, 5)"
      @click="asset = r.id"
    >
      <span>{{ r.name }}</span>
      <div>
        <i :style="{ width: (r.hours / totals.ranked[0].hours) * 100 + '%' }" />
      </div>
      <b>{{ Number(r.hours).toFixed(2) }}h</b><small>{{ r.stops }} stops</small>
    </button>
    <p>
      Dates use {{ p.settings.timezone }}. Time is clipped to the selected
      dates. Overlapping events count once per asset. Table search narrows the
      list and export, not these totals.
    </p>
  </article>
</template>
<style scoped>
.loss {
  padding: 18px 22px;
  margin-bottom: 18px;
}
.row {
  flex-wrap: wrap;
}
.filters,
.totals {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
  gap: 12px;
}
.filters label {
  min-width: 0;
}
.totals {
  background: var(--bg);
  border-radius: 9px;
  padding: 14px;
  margin-bottom: 12px;
}
.totals strong {
  display: block;
  font-size: 24px;
  margin-top: 5px;
}
.rank {
  display: grid;
  grid-template-columns: 28% 1fr 65px 55px;
  width: 100%;
  font-size: 12px;
  text-align: left;
}
.rank div {
  background: var(--line);
  border-radius: 5px;
}
.rank i {
  display: block;
  background: #0d9488;
  border-radius: 5px;
  height: 9px;
}
.rank b {
  text-align: right;
}
.rank small {
  margin: 0;
}
.loss p {
  font-size: 12px;
  margin-top: 12px;
}
</style>
