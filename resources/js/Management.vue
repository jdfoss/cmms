<script setup>
import { computed, ref, watch } from "vue";
import { useForm } from "@inertiajs/vue3";
import { shiftDate } from "./planning";
const props = defineProps(["p", "page"]);
defineEmits(["open"]);
const t = computed(() => props.p.tables);
const finance = props.page === "projects";
const money = (n) =>
  Number(n).toLocaleString("en-GB", {
    style: "currency",
    currency: props.p.settings.currency,
  });
const spend = (id) =>
  t.value.projectCosts
    .filter((x) => x.project_id === id)
    .reduce((a, x) => a + Math.round(x.total * 100), 0) / 100;
const soon = computed(() =>
  ["certificates", "competencies", "contractors", "calibrations"]
    .flatMap((k) =>
      (k === "certificates" ? t.value.dueCertificates || [] : t.value[k])
        .filter((x) => x.due <= shiftDate(props.p.today, 30))
        .map((x) => ({ ...x, k })),
    )
    .sort((a, b) => a.due.localeCompare(b.due)),
);
const jobs = computed(() =>
  t.value.orders.filter((x) => !x.completed_at && x.status !== "Cancelled"),
);
const id = ref(jobs.value[0]?.id);
watch(jobs, (list) => {
  if (!list.some((j) => j.id === id.value)) {
    id.value = list[0]?.id;
    clear();
  }
});
const permits = computed(() =>
  t.value.permits.filter((x) => x.order_id === id.value),
);
const permit = computed(() => permits.value[0]);
const f = useForm({
  category: "Labour",
  quantity: 1,
  rate: 0,
  description: "",
  contractor_id: "",
  valid_until: props.p.today,
  hazards: "",
  controls: "",
  isolation: "",
  ppe: "",
  permit: null,
});
const saved = ref("");
function clear() {
  f.reset();
  f.clearErrors();
  saved.value = "";
}
function save(mode) {
  f.permit = permit.value?.id;
  saved.value = "";
  f.post("/management/" + props.p.site + "/" + id.value + "/" + mode, {
    preserveScroll: true,
    onSuccess: () => {
      clear();
      saved.value = "Saved · " + mode;
    },
  });
}
</script>
<template>
  <article class="module card">
    <template v-if="finance">
      <h2>Project budgets</h2>
      <p>
        Actual cost includes posted charges, net stock usage and other recorded
        costs.
      </p>
      <div class="row" v-for="x in t.projects">
        <button @click="$emit('open', 'projects', x)">{{ x.name }}</button><span
          >{{ money(spend(x.id)) }} of {{ money(x.budget) }}</span
        ><strong :class="{ danger: spend(x.id) > x.budget }"
          >{{ money(x.budget - spend(x.id)) }} remaining</strong
        >
      </div>
    </template>
    <template v-else>
      <h2>
        Expired or due within 30 days ·
        {{
          soon.filter((x) => x.k !== "certificates").length +
          (p.pages.dueCount || 0)
        }}
      </h2>
      <p v-if="p.pages.dueCount > 30">
        Showing the first 30 certificates by expiry. See the full register below
        on Compliance.
      </p>
      <div class="row" v-for="x in soon">
        <button @click="$emit('open', x.k, x)">{{ x.name }}</button><small>{{
          x.k
        }}</small
        ><strong :class="{ danger: x.due < p.today }">{{ x.due }}</strong>
      </div>
    </template>
    <template v-if="jobs.length && (finance || page === 'certificates')">
      <h3>{{ finance ? "Record work order costs" : "Permit to work" }}</h3>
      <label
        >Open job<select v-search v-model="id" @change="clear">
          <option v-for="j in jobs" :value="j.id">
            WO-{{ j.id }} · {{ j.name }}
          </option>
        </select></label
      >
      <template v-if="finance">
        <div class="fields">
          <label
            >Category<select v-search v-model="f.category">
              <option
                v-for="c in [
                  'Labour',
                  'Overtime',
                  'Contractor',
                  'Hire',
                  'Travel',
                  'Consumables',
                  'Other',
                ]"
              >
                {{ c }}
              </option>
            </select></label
          >
          <label v-if="f.category === 'Contractor'"
            >Contractor<select v-search v-model="f.contractor_id">
              <option v-for="x in t.contractors" :value="x.id">
                {{ x.name }}
              </option>
            </select></label
          >
          <label>Description<input v-model="f.description" /></label
          ><label
            >Hours or units<input type="number" step=".01" v-model="f.quantity"
          /></label>
          <label
            >Rate ({{
              p.settings.currency === "GBP" ? "£" : p.settings.currency
            }})<input type="number" step=".01" v-model="f.rate" /></label
          ><button
            class="primary"
            :disabled="f.processing"
            @click="save('charge')"
          >
            Post {{ money(f.quantity * f.rate) }}
          </button>
        </div>
        <div
          class="row"
          v-for="x in t.charges.filter((x) => x.order_id === id)"
        >
          <span>{{ x.category }} · {{ x.description }}</span
          ><strong>{{ money(x.total) }}</strong>
        </div>
      </template>
      <template v-else>
        <p>
          Suspension immediately puts live work on hold and stops all timers.
          Notify the team directly. Verify physical safeguards on site. A
          different manager must issue the permit.
        </p>
        <div v-if="permit" class="row">
          <strong
            >#{{ permit.id }} · {{ permit.status }} through
            {{ permit.valid_until }}</strong
          ><button
            class="outline"
            v-if="permit.status === 'Pending'"
            :disabled="f.processing || permit.author === p.user.id"
            @click="save('issue')"
          >
            Issue permit</button
          ><button
            class="outline"
            v-if="permit.status === 'Issued'"
            :disabled="f.processing"
            @click="save('suspend')"
          >
            Suspend
          </button>
        </div>
        <details v-for="x in permits" :open="x.id === permit.id">
          <summary>#{{ x.id }} · {{ x.status }} · {{ x.valid_until }}</summary>
          <p>Hazards · {{ x.hazards }}</p>
          <p>Controls · {{ x.controls }}</p>
          <p>Isolation · {{ x.isolation }}</p>
          <p>PPE · {{ x.ppe }}</p>
        </details>
        <div class="fields">
          <label
            v-for="(name, k) in {
              hazards: 'Hazards',
              controls: 'Method and controls',
              isolation: 'Isolation and lockout',
              ppe: 'PPE',
            }"
            >{{ name }}<textarea v-model="f[k]" /></label
          ><label
            >Valid through<input type="date" v-model="f.valid_until"
          /></label>
          <button
            class="primary"
            :disabled="f.processing"
            @click="save('prepare')"
          >
            {{ permit ? "Replace permit" : "Prepare permit" }}
          </button>
        </div>
      </template>
      <p class="danger" v-for="e in f.errors">{{ e }}</p>
      <p role="status">{{ saved }}</p>
    </template>
  </article>
</template>
