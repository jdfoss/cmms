<script setup>
import { computed, ref } from "vue";
import { useForm } from "@inertiajs/vue3";
const props = defineProps(["p", "page"]);
defineEmits(["buy", "low"]);
const t = computed(() => props.p.tables);
const stock = props.page === "parts";
const open = computed(() =>
  t.value.purchases.filter((x) => ["Requested", "Ordered"].includes(x.status)),
);
const low = computed(() =>
  t.value.parts.filter((x) => x.available <= x.minimum),
);
const f = useForm({
  part: t.value.parts[0]?.id,
  job: "",
  po: open.value[0]?.id,
  units: 1,
  mode: stock ? "reserve" : "receive",
  paid: "",
  expected: 0,
});
const part = computed(() => t.value.parts.find((x) => x.id === f.part));
const po = computed(() => open.value.find((x) => x.id === f.po));
const held = computed(() =>
  t.value.reservations.filter((x) => x.part_id === f.part),
);
const pending = (x) =>
  open.value
    .filter((o) => o.part_id === x.id)
    .reduce((n, o) => n + o.units - o.received, 0);
const message = ref("");
function save(mode) {
  f.mode = mode;
  f.expected = stock ? part.value.quantity : po.value.received;
  message.value = "";
  f.post("/stores/" + props.p.site, {
    preserveScroll: true,
    onSuccess: () => {
      message.value = "Saved · " + mode;
      f.paid = "";
      if (!po.value) f.po = open.value[0]?.id;
    },
  });
}
</script>
<template>
  <article class="card module">
    <template v-if="stock">
      <h2>Stock control</h2>
      <div class="fields" v-if="part">
        <label
          >Part<select
            v-search="
              p.pages.large?.parts
                ? { type: 'parts', site: p.site, items: p.tables.parts }
                : null
            "
            v-model="f.part"
          >
            <option v-for="x in t.parts" :value="x.id">
              {{ x.sku }} · {{ x.name }}
            </option>
          </select></label
        >
        <label
          >Action<select v-search v-model="f.mode">
            <option value="reserve">Set reservation</option>
            <option value="issue">Issue to order</option>
            <option value="count">Stocktake</option>
          </select></label
        >
        <label v-if="f.mode !== 'count'"
          >Work order<select v-search v-model="f.job">
            <option value="">Choose job</option>
            <option
              v-for="o in t.orders.filter(
                (x) => !x.completed_at && x.status !== 'Cancelled',
              )"
              :value="o.id"
            >
              WO-{{ o.id }} · {{ o.name }}
            </option>
          </select></label
        >
        <label
          >{{ f.mode === "count" ? "Counted stock" : "Units"
          }}<input type="number" v-model.number="f.units" min="0"
        /></label>
        <button class="primary" :disabled="f.processing" @click="save(f.mode)">
          Apply
        </button>
      </div>
      <p v-if="part">
        {{ part.available }} available · {{ part.reserved }} reserved · Set a
        reservation to zero to release it.
      </p>
      <button
        v-for="r in held"
        class="outline"
        @click="
          f.job = r.job_id;
          f.units = r.units;
          f.mode = 'issue';
        "
      >
        WO-{{ r.job_id }} · {{ r.units }} held
      </button>
      <h3>Replenishment · {{ p.inventory.low }} low</h3>
      <button v-if="p.inventory.low > low.length" @click="$emit('low')">
        Show all low stock
      </button>
      <div class="row" v-for="x in low">
        <span
          >{{ x.name }} · {{ x.available }} available ·
          {{ pending(x) }} pending</span
        ><button
          v-if="pending(x) + x.available <= x.minimum"
          class="outline"
          @click="
            $emit('buy', {
              name: 'Replenish ' + x.sku,
              part_id: x.id,
              supplier_id: x.supplier_id,
              units: Math.max(
                x.reorder || 1,
                x.minimum + 1 - x.available - pending(x),
              ),
            })
          "
        >
          Reorder
        </button>
      </div>
    </template>
    <template v-else>
      <h2>Open purchases · {{ open.length }}</h2>
      <p>
        Managers submit requisitions for another manager or administrator to
        approve.
      </p>
      <div class="fields" v-if="po">
        <label
          >Order<select v-search v-model="f.po" @change="f.paid = ''">
            <option v-for="o in open" :value="o.id">
              PO-{{ o.group_id || o.id }} · Line {{ o.id }} ·
              {{ t.parts.find((x) => x.id === o.part_id)?.name }} ·
              {{ o.name }} · {{ o.status }}
            </option>
          </select></label
        >
        <template v-if="po.status === 'Ordered'"
          ><label
            >Delivery · {{ po.units - po.received }} outstanding<input
              type="number"
              min="1"
              v-model.number="f.units"
          /></label>
          <label
            >Actual unit price<input
              type="number"
              step=".01"
              min="0"
              v-model="f.paid"
              :placeholder="po.unit_cost" /></label
          ><button
            class="primary"
            :disabled="f.processing"
            @click="save('receive')"
          >
            Record delivery
          </button></template
        >
        <button
          v-else
          class="primary"
          :disabled="f.processing || po.requested_by === p.user.id"
          @click="save('approve')"
        >
          Approve request
        </button>
        <button
          class="outline"
          :disabled="f.processing"
          @click="save('cancel')"
        >
          Cancel outstanding
        </button>
      </div>
    </template>
    <p role="alert" class="danger" v-for="e in f.errors">{{ e }}</p>
    <p role="status">{{ message }}</p>
  </article>
</template>
