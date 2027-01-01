<script setup>
import { removeUpload } from "./remove";
import MeterTrend from "./MeterTrend.vue";
import { computed, ref } from "vue";
import { localTime } from "./planning";
import { useForm } from "@inertiajs/vue3";
import JsBarcode from "jsbarcode";
import { ArrowRightLeft, Copy, Printer, Plus, Pencil } from "lucide-vue-next";
const {
  p,
  asset: a,
  manager,
  qr,
} = defineProps(["p", "asset", "manager", "qr"]);
const emit = defineEmits(["saved", "edit", "open", "close", "batch"]);
const tab = ref("Overview"),
  op = ref(""),
  form = useForm({
    ids: [a.id],
    part_id: "",
    units: 1,
    file: null,
    caption: "",
    name: "",
    claim: null,
    result: "",
    reason: "",
    destination: "",
  });
const assetRef = "AST-" + String(a.id).padStart(4, "0");
const barcode = document.createElementNS("http://www.w3.org/2000/svg", "svg");
JsBarcode(barcode, assetRef, { height: 42, width: 1.6, fontSize: 13 });
const code = barcode.outerHTML;
const tabs = [
  "Overview",
  "Specifications",
  "Components",
  "Work orders",
  "PPM",
  "History",
  "Parts",
  "Readings",
  "Downtime",
  ...(manager ? ["Costs"] : []),
  "Documents",
  "Photographs",
  "Warranty",
  ...(manager ? ["Activity"] : []),
];
const localDate = (v) =>
  v ? localTime(v, p.settings.timezone).replace("T", " ") : "";
const related = (t) => (p.tables[t] || []).filter((r) => r.asset_id === a.id);
const jobs = computed(() => related("orders"));
const find = (t, id) => p.tables[t]?.find((r) => r.id == id);
const children = computed(() =>
  p.tables.assets.filter((x) => x.parent_id === a.id),
);
const history = computed(() =>
  [
    "orders",
    "readings",
    "downtime",
    "inspections",
    "requests",
    "calibrations",
    "claims",
    "photos",
    "previous",
  ]
    .flatMap((t) =>
      related(t).flatMap((r) => {
        const item = {
          t,
          r,
          name: r.name || r.caption,
          date: r.created_at || r.started || r.due,
        };
        return r.completed_at
          ? [
              item,
              { ...item, name: "Completed · " + r.name, date: r.completed_at },
            ]
          : [item];
      }),
    )
    .sort((x, y) => String(y.date).localeCompare(String(x.date))),
);
const money = (v) =>
  v == null
    ? "—"
    : Number(v).toLocaleString("en-GB", {
        style: "currency",
        currency: p.settings.currency,
      });
const partCost = (id) =>
  p.tables.movements
    .filter((m) => m.job_id === id)
    .reduce((s, m) => s - m.price * m.amount, 0);
const jobCost = (r) =>
  Number(
    p.tables.costs?.find((x) => x.id === r.id)?.total ??
      Number(r.cost) + partCost(r.id),
  );
const table = computed(
  () =>
    ({
      "Work orders": "orders",
      PPM: "plans",
      Readings: "readings",
      Downtime: "downtime",
      Documents: "documents",
    })[tab.value],
);
const overview = computed(() => ({
  Category: a.category,
  Location: find("locations", a.location_id)?.name,
  Manufacturer: a.manufacturer,
  Model: a.model,
  "Serial number": a.serial,
  Criticality: a.criticality,
  Condition: a.condition,
  Commissioned: a.commissioned,
  Retired: a.retired,
  "Planned replacement": a.replace_on,
  Notes: a.notes,
}));
function send(k) {
  form.post("/assets/" + p.site + "/" + k, {
    preserveScroll: true,
    onSuccess() {
      op.value = "";
      form.reset();
      emit("saved");
      if (k === "transfer") emit("close");
    },
  });
}
function duplicate() {
  const r = {
    ...a,
    name: a.name + " (copy)",
    id: null,
    serial: null,
    commissioned: null,
    retired: null,
    warranty_until: null,
    replace_on: null,
    status: "Awaiting installation",
  };
  emit("edit", "assets", r);
}
function print() {
  window.print();
}
</script>
<template>
  <div class="assetdetail">
    <div class="row">
      <h1>{{ a.name }}</h1>
      <span
        class="pill"
        :class="a.status === 'Operational' ? 'teal' : 'grey'"
        >{{ a.status }}</span
      >
    </div>
    <div class="buttons">
      <button v-if="manager" @click="emit('edit', 'assets', a)">
        <Pencil />Edit
      </button>
      <button v-if="manager" @click="duplicate"><Copy />Duplicate</button>
      <button
        v-if="manager && p.sites.length > 1"
        @click="op = op ? '' : 'transfer'"
      >
        <ArrowRightLeft />Transfer
      </button>
      <button @click="print"><Printer />Print label</button>
      <button
        v-if="a.status !== 'Retired'"
        class="outline"
        @click="emit('edit', 'requests', { asset_id: a.id })"
      >
        Report fault
      </button>
      <button
        v-if="a.status !== 'Retired'"
        class="primary"
        @click="emit('edit', 'orders', { asset_id: a.id })"
      >
        <Plus />New work order
      </button>
    </div>
    <form v-if="op === 'transfer'" @submit.prevent="send('transfer')">
      <label
        >Destination site<select v-search required v-model="form.destination">
          <option value="">Select site</option>
          <option
            v-for="s in p.sites.filter((s) => s.id !== p.site)"
            :value="s.id"
          >
            {{ s.name }}
          </option>
        </select></label
      >
      <label>Reason for transfer<input v-model="form.reason" required /></label>
      <p>
        Old site records stay at their original site. Plans pause. The parent,
        location and compatible part links will be cleared. Photographs move
        with the asset.
      </p>
      <button class="primary" :disabled="form.processing">
        Confirm transfer
      </button>
    </form>
    <p v-for="msg in form.errors" class="danger">{{ msg }}</p>
    <label class="phone-tabs"
      >Section<select v-model="tab" @change="form.clearErrors()">
        <option v-for="t in tabs">{{ t }}</option>
      </select></label
    >
    <div class="tabs assettabs">
      <button
        v-for="t in tabs"
        :class="{ current: t === tab }"
        @click="
          tab = t;
          form.clearErrors();
        "
      >
        {{ t }}
      </button>
    </div>
    <div v-show="tab === 'Overview'" class="overview">
      <dl>
        <template v-for="(v, k) in overview"
          ><dt>{{ k }}</dt>
          <dd>{{ v || "—" }}</dd></template
        >
      </dl>
      <div class="tagcol">
        <img
          class="cover"
          v-if="related('photos').length"
          :src="'/photo/' + related('photos').at(-1).id"
          alt="Asset photograph"
        />
        <div class="printlabel">
          <strong>{{ a.name }}</strong><img
            :src="qr"
            alt="Asset QR code"
            width="142"
          />
          <div v-html="code"></div>
        </div>
      </div>
    </div>
    <template v-if="tab === 'Specifications'">
      <dl>
        <template v-for="(v, k) in a.specifications"
          ><dt>{{ k }}</dt>
          <dd>{{ v }}</dd></template
        >
      </dl>
      <p v-if="!Object.keys(a.specifications || {}).length">
        No specifications recorded.
      </p>
    </template>
    <template v-if="tab === 'Components'">
      <button
        v-if="a.parent_id"
        @click="emit('open', 'assets', find('assets', a.parent_id))"
      >
        Parent · {{ find("assets", a.parent_id)?.name }}
      </button>
      <button
        class="entry"
        v-for="r in children"
        @click="emit('open', 'assets', r)"
      >
        {{ r.name }}<small>{{ r.status }}</small>
      </button>
      <p v-if="!children.length">No child assets</p>
      <button
        v-if="manager"
        class="outline"
        @click="
          emit('edit', 'assets', {
            parent_id: a.id,
            location_id: a.location_id,
          })
        "
      >
        Add component
      </button>
    </template>
    <div
      class="row"
      v-if="
        ['History', 'Work orders', 'Costs'].includes(tab) &&
        p.pages.orders.last > 1
      "
    >
      <span
        >Work orders · page {{ p.pages.orders.number }} of
        {{ p.pages.orders.last }}</span
      >
      <button
        v-if="p.pages.orders.number > 1"
        @click="emit('batch', p.pages.orders.number - 1)"
      >
        Previous orders
      </button>
      <button
        v-if="p.pages.orders.number < p.pages.orders.last"
        @click="emit('batch', p.pages.orders.number + 1)"
      >
        More orders
      </button>
    </div>
    <template v-if="table">
      <MeterTrend v-if="table === 'readings'" :rows="related(table)" />
      <button
        class="entry"
        v-for="r in related(table)"
        @click="emit('open', table, r)"
      >
        {{ r.name
        }}<span
          >{{ r.status || (r.reading != null ? r.reading + " " + r.unit : "") }}
          <small>{{
            r.due || localDate(r.created_at || r.started)
          }}</small></span
        >
      </button>
      <p v-if="!related(table).length">No records for this asset</p>
      <button
        v-if="p.can.includes(table) && a.status !== 'Retired'"
        class="outline"
        @click="emit('edit', table, { asset_id: a.id })"
      >
        <Plus />Add record
      </button>
    </template>
    <template v-if="tab === 'History'">
      <div v-for="h in history" class="entry">
        <div>
          <small
            >{{ h.r.source || h.t }} ·
            {{ p.sites.find((s) => s.id === h.r.site_id)?.name }} ·
            {{ h.date?.slice(0, 16) }}</small
          >{{ h.name }}
          <p v-if="h.date === h.r.completed_at">{{ h.r.resolution }}</p>
        </div>
        <button
          v-if="!['photos', 'claims', 'previous'].includes(h.t)"
          @click="emit('open', h.t, h.r)"
        >
          View
        </button>
      </div>
      <p v-if="!history.length">No maintenance history recorded</p>
    </template>
    <template v-if="tab === 'Parts'">
      <div class="entry" v-for="r in related('bom')">
        <span
          >{{ find("parts", r.part_id)?.name
          }}<small
            >{{ r.units }} required ·
            {{ find("parts", r.part_id)?.quantity }} in stock</small
          ></span
        >
        <button
          v-if="manager"
          @click="
            form.part_id = r.part_id;
            form.units = 0;
            send('part');
          "
        >
          Remove
        </button>
      </div>
      <form v-if="manager" @submit.prevent="send('part')">
        <label
          >Compatible part<select
            v-search="
              p.pages.large?.parts
                ? { type: 'parts', site: p.site, items: p.tables.parts }
                : null
            "
            v-model="form.part_id"
            required
          >
            <option value="">Select part</option>
            <option v-for="r in p.tables.parts" :value="r.id">
              {{ r.sku }} · {{ r.name }}
            </option>
          </select></label
        >
        <label
          >Quantity required<input
            type="number"
            min="1"
            v-model="form.units"
            required
        /></label>
        <button class="primary" :disabled="form.processing">Save part</button>
      </form>
    </template>
    <template v-if="tab === 'Costs'">
      <dl>
        <dt>Purchase cost</dt>
        <dd>{{ money(a.purchase_cost) }}</dd>
        <dt>Replacement cost</dt>
        <dd>{{ money(a.replacement_cost) }}</dd>
        <dt>Site maintenance incl. parts</dt>
        <dd>{{ money(p.tables.assetCost) }}</dd>
      </dl>
      <div class="entry" v-for="r in jobs">
        {{ r.name }}<b>{{ money(jobCost(r)) }}</b>
      </div>
    </template>
    <template v-if="tab === 'Photographs'">
      <template v-if="manager"
        ><button
          v-for="r in related('photos')"
          @click="removeUpload('asset_photos', r.id)"
        >
          Delete {{ r.caption }}
        </button></template
      >
      <div class="gallery">
        <a
          v-for="r in related('photos')"
          :href="'/photo/' + r.id"
          target="_blank"
          rel="noopener"
          ><img :src="'/photo/' + r.id" :alt="r.caption" />{{ r.caption }}</a
        >
      </div>
      <form
        v-if="manager"
        @submit.prevent="
          send('photo');
          $event.target.reset();
        "
      >
        <label
          >Photograph (up to 24 MB)<input
            type="file"
            accept="image/png,image/jpeg,image/webp"
            @change="form.file = $event.target.files[0]"
            required
        /></label>
        <label>Caption<input v-model="form.caption" required /></label
        ><button class="primary" :disabled="form.processing">
          Upload photograph
        </button>
      </form>
    </template>
    <template v-if="tab === 'Warranty'">
      <dl>
        <dt>Provider</dt>
        <dd>{{ a.warranty_provider || "—" }}</dd>
        <dt>Expiry</dt>
        <dd>{{ a.warranty_until || "—" }}</dd>
      </dl>
      <div class="entry" v-for="r in related('claims')">
        {{ r.name }} · {{ r.status
        }}<template v-if="r.status === 'Open'"
          ><button
            v-for="result in ['Accepted', 'Rejected']"
            @click="
              form.claim = r.id;
              form.result = result;
              send('resolve');
            "
          >
            {{ result }}
          </button></template
        >
      </div>
      <form v-if="manager" @submit.prevent="send('claim')">
        <label
          >Claim reference and details<input
            required
            v-model="form.name" /></label
        ><button class="primary" :disabled="form.processing">
          Record claim
        </button>
      </form>
    </template>
    <template v-if="tab === 'Activity'"
      ><div
        class="entry"
        v-for="e in p.tables.audit.filter((r) => r.record === a.id)"
      >
        {{ e.action
        }}<small
          >{{ e.created_at.slice(0, 16) }} ·
          {{ find("users", e.actor)?.name || "User " + e.actor }}</small
        >
      </div></template
    >
  </div>
</template>
<style>
.dialog.wide {
  width: min(890px, 100%);
}
.assetform,
.overview {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0 22px;
}
.assetform label {
  margin: 8px 0;
  min-width: 0;
}
.overview {
  grid-template-columns: 1fr 220px;
}
.tagcol {
  text-align: center;
}
.printlabel svg {
  width: 175px;
  height: auto;
  stroke: none;
  max-width: 100%;
}
.printlabel {
  display: grid;
  justify-items: center;
  align-items: center;
  border: 1px solid #cedce4;
  background: white;
  color: #102337;
  border-radius: 10px;
  margin-top: 18px;
  padding: 14px;
  break-inside: avoid;
}
.tabs,
.buttons {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 15px;
  margin: 16px 0;
  font-size: 13px;
}
.tabs {
  padding: 10px;
  border-radius: 9px;
  background: var(--bg);
  gap: 3px;
}
.tabs button {
  color: var(--sub);
  padding: 8px 11px;
  border-radius: 6px;
}
.tabs .current {
  color: var(--accent);
  background: var(--panel);
  box-shadow: 0 1px 4px #1232;
}
.buttons .outline {
  margin-left: auto;
}
.entry {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  border-bottom: 1px solid var(--line);
  width: 100%;
  text-align: left;
  padding: 14px 0;
}
.assetdetail form,
.assetdetail .outline {
  margin-top: 8px;
}
.gallery {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
  gap: 12px;
}
.gallery img,
.cover {
  width: 100%;
  max-height: 220px;
  object-fit: cover;
  border-radius: 9px;
}
@media (max-width: 660px) {
  .assetform,
  .overview {
    grid-template-columns: 1fr;
  }
  .buttons .outline {
    margin-left: 0;
  }
  .wide .row {
    flex-wrap: wrap;
  }
  .wide .row input {
    width: 40%;
  }
}
@media print {
  body * {
    visibility: hidden;
  }
  .printlabel,
  .printlabel * {
    visibility: visible;
  }
  .printlabel {
    position: fixed;
    top: 0;
    left: 0;
    width: 70mm;
    margin: 0;
  }
  .overview {
    display: block !important;
  }
  .overlay,
  .dialog.wide {
    overflow: visible;
    position: static;
    box-shadow: none;
  }
}
</style>
