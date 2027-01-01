<script setup>
import { computed, ref } from "vue";
const props = defineProps(["rows"]);
const series = ref("");
const key = (r) => r.name + " (" + r.unit + ")";
const names = computed(() => [...new Set(props.rows.map(key))]);
const points = computed(() => {
  const values = props.rows
    .filter((r) => key(r) === (series.value || names.value[0]))
    .reverse();
  const y = values.map((r) => Number(r.reading)),
    low = Math.min(...y),
    high = Math.max(...y);
  return values.map((r, i) => ({
    x: 10 + (580 * i) / Math.max(1, y.length - 1),
    y: high === low ? 60 : 110 - (100 * (y[i] - low)) / (high - low),
    text: r.created_at.slice(0, 16) + " · " + r.reading + " " + r.unit,
  }));
});
</script>
<template>
  <div v-if="points.length" class="card trend">
    <div class="row">
      <h2>Reading trend</h2>
      <select aria-label="Meter" v-model="series">
        <option v-for="(name, i) in names" :value="i ? name : ''">
          {{ name }}
        </option>
      </select>
    </div>
    <svg
      viewBox="0 0 600 120"
      role="img"
      aria-label="Recorded values in entry order"
    >
      <polyline
        :points="points.map((v) => v.x + ',' + v.y).join(' ')"
        fill="none"
        stroke="currentColor"
        stroke-width="2"
      />
      <circle v-for="v in points" :cx="v.x" :cy="v.y" r="4" fill="currentColor">
        <title>{{ v.text }}</title>
      </circle>
    </svg>
    <div class="row">
      <small>{{ points[0].text }}</small
      ><small v-if="points.length > 1">{{ points.at(-1).text }}</small>
    </div>
  </div>
</template>
<style scoped>
.trend {
  padding: 12px;
}
.trend svg {
  width: 100%;
  height: auto;
  color: var(--accent);
}
</style>
