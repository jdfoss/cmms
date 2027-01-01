<script setup>
import { CircleCheck, TriangleAlert, CircleX } from "lucide-vue-next";
defineProps(["checks"]);
</script>
<template>
  <div class="checks">
    <div v-for="[label, value, status] in checks" :key="label">
      <component
        :is="
          status === false
            ? CircleX
            : status === 'review'
              ? TriangleAlert
              : CircleCheck
        "
        :style="{
          color:
            status === false
              ? '#b91c1c'
              : status === 'review'
                ? '#b45309'
                : '#087f73',
        }"
        :aria-label="
          status === false ? 'Failed' : status === 'review' ? 'Review' : 'OK'
        "
      />
      <span>{{ label }}</span><strong>{{ value }}</strong>
    </div>
  </div>
</template>
<style scoped>
.checks > div {
  display: grid;
  grid-template-columns: 20px 1fr 1.2fr;
  gap: 10px;
  padding: 12px 0;
  align-items: center;
  border-bottom: 1px solid var(--line);
  font-size: 13px;
}
.checks strong {
  text-align: right;
  overflow-wrap: anywhere;
  font-weight: 550;
}
</style>
