<script setup>
import { ref, computed, watch, onUnmounted } from "vue";
import { useForm } from "@inertiajs/vue3";
import {
  Boxes,
  Search,
  Upload,
  Download,
  ChevronRight,
  ChevronDown,
  Network,
  List,
  ShieldAlert,
} from "lucide-vue-next";
import Papa from "papaparse";
import { dateOrder, decode, normalise } from "./spreadsheet";
const { p, initial } = defineProps(["p", "manager", "initial"]);
const emit = defineEmits(["open", "register"]);
const server = computed(() => p.pages.assets);
const bulkAll = ref(false),
  allBranches = ref(false),
  busy = ref(false);
const initialParams = new URLSearchParams(location.search);
allBranches.value = initialParams.get("allBranches") === "1";
let searchTimer;
onUnmounted(() => clearTimeout(searchTimer));
function filters() {
  return {
    registerSearch: q.value,
    state: status.value,
    category: category.value,
    warranty: +warranty.value,
    tree: +tree.value,
    expand: expanded.value.join(","),
    allBranches: +allBranches.value,
  };
}
function fetchPage(n = 1) {
  if (!p.pages.large?.assets) return;
  busy.value = true;
  emit("register", { ...filters(), register: n }, () => (busy.value = false));
}

const q = ref(initialParams.get("registerSearch") || ""),
  status = ref(initial),
  category = ref(initialParams.get("category") || ""),
  tree = ref(initialParams.get("tree") === "1"),
  expanded = ref(
    (initialParams.get("expand") || "").split(",").filter(Boolean).map(Number),
  ),
  selected = ref([]),
  page = ref(1),
  upload = ref(false),
  issue = ref(""),
  warranty = ref(initialParams.get("warranty") === "1");
const form = useForm({
    versions: {},
    ids: [],
    field: "criticality",
    value: "",
  }),
  batch = useForm({ rows: [], duplicates: "" });
const source = ref([]),
  order = ref(""),
  askOrder = ref(false);
// Preview and send the same converted values.
watch(
  [source, order],
  () => (batch.rows = source.value.map((row) => normalise(row, order.value))),
);
const refno = (id) => "AST-" + String(id).padStart(4, "0");
const assets = computed(() => p.tables.assets);
const locationName = (a) =>
  p.tables.locations.find((x) => x.id === a.location_id)?.name || "—";
const expiring = (a) =>
  a.warranty_until &&
  Date.parse(a.warranty_until) - Date.parse(p.today) <= 30 * 86400000;
const visible = computed(() => {
  let all = assets.value;
  if (server.value) return all;
  if (tree.value) {
    const children = new Map();
    for (const a of all) {
      if (!children.has(a.parent_id)) children.set(a.parent_id, []);
      children.get(a.parent_id).push(a);
    }
    const stack = (children.get(null) || []).map((a) => [a, 0]).reverse();
    all = [];
    while (stack.length) {
      const [a, depth] = stack.pop(),
        sub = children.get(a.id) || [];
      all.push({ ...a, depth, branch: sub.length });
      if (expanded.value.includes(a.id))
        for (const child of [...sub].reverse()) stack.push([child, depth + 1]);
    }
  }
  return all.filter(
    (a) =>
      (!status.value || status.value === a.status) &&
      (!category.value || category.value === a.category) &&
      (!warranty.value || expiring(a)) &&
      [
        a.name,
        a.model,
        a.serial,
        a.manufacturer,
        a.category,
        refno(a.id),
        locationName(a),
      ]
        .join(" ")
        .toLowerCase()
        .includes(q.value.toLowerCase()),
  );
});
const slice = computed(() =>
  server.value
    ? visible.value
    : visible.value.slice((page.value - 1) * 20, page.value * 20),
);
const total = computed(() => server.value?.count ?? visible.value.length);
watch([q, status, category, warranty, tree, expanded, allBranches], () => {
  page.value = 1;
  selected.value = [];
  bulkAll.value = false;
  if (!p.pages.large?.assets) return;
  busy.value = true;
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => fetchPage(), 220);
});
watch(visible, (rows) => {
  if (!server.value && (page.value - 1) * 20 >= rows.length) page.value = 1;
});
function exportAll() {
  location.assign(
    "/download/" + p.site + "/assets?" + new URLSearchParams(filters()),
  );
}
function hierarchy() {
  tree.value = !tree.value;
  q.value = "";
  category.value = "";
  status.value = "";
  warranty.value = false;
}
// The export writes the same columns, so an exported file can be imported.
const headers = p.importColumns;
const defaults = { criticality: "Normal", status: "Operational" };
function template() {
  const a = document.createElement("a");
  a.href = URL.createObjectURL(
    new Blob(["\uFEFF" + Papa.unparse({ fields: headers, data: [] })], {
      type: "text/csv",
    }),
  );
  a.download = "asset-template.csv";
  a.click();
  URL.revokeObjectURL(a.href);
}
// Spreadsheet dates arrive as Date objects. Exports protect formula-like text
// with an apostrophe.
const cell = (v) =>
  v instanceof Date
    ? v.toISOString().slice(0, 10)
    : String(v ?? "")
        .trim()
        .replace(/^'(?=\s*[=+@-])/, "");
async function parse(e) {
  const file = e.target.files[0];
  source.value = [];
  askOrder.value = false;
  batch.duplicates = "";
  batch.clearErrors();
  issue.value = "";
  if (!file) return;
  try {
    if (file.size > 5000000) throw Error("Limit files to 5 MB.");
    let data;
    if (/\.xlsx$/i.test(file.name))
      data = await (await import("read-excel-file/browser")).readSheet(file);
    else {
      const result = Papa.parse(decode(await file.arrayBuffer()), {
        skipEmptyLines: "greedy",
      });
      if (result.errors.some((e) => e.type !== "Delimiter"))
        throw Error("Check CSV quoting and separators.");
      data = result.data;
    }
    const keys = data.shift()?.map((k) =>
      String(k)
        .replace(/^\uFEFF/, "")
        .trim()
        .toLowerCase(),
    );
    if (
      !keys?.includes("name") ||
      keys.some((k) => !headers.includes(k)) ||
      new Set(keys).size !== keys.length
    )
      throw Error(
        "Use the template headings, including name. " +
          ((keys || []).filter((k) => !headers.includes(k)).length
            ? "Unknown: " + keys.filter((k) => !headers.includes(k)).join(", ")
            : "Remove repeated columns."),
      );
    if (!data.length || data.length > 5000)
      throw Error("Import between 1 and 5,000 rows.");
    const rows = data.map((row) => {
      const r = Object.fromEntries(keys.map((k, i) => [k, cell(row[i])]));
      for (const k in defaults) r[k] ||= defaults[k];
      return r;
    });
    const written = dateOrder(rows);
    askOrder.value = written === "ask";
    order.value = written === "mdy" ? "mdy" : "dmy";
    source.value = rows;
  } catch (err) {
    issue.value = err.message;
  }
}
function importRows(duplicates = "") {
  batch.duplicates = duplicates;
  batch.post("/assets/" + p.site + "/import", {
    onSuccess() {
      upload.value = false;
      source.value = [];
      batch.reset();
      tree.value = false;
      q.value = "";
      status.value = "";
      category.value = "";
      warranty.value = false;
    },
  });
}
function bulk() {
  form.ids = selected.value;
  form.versions = Object.fromEntries(
    p.tables.assets
      .filter((x) => form.ids.includes(x.id))
      .map((x) => [x.id, x.edit_version]),
  );
  if (
    bulkAll.value &&
    !confirm("Apply this change to all " + total.value + " matching assets?")
  )
    return;
  form.transform((data) =>
    bulkAll.value
      ? { ...data, ...filters(), snapshot: p.pages.snapshot }
      : data,
  );
  form.post("/assets/" + p.site + "/bulk", {
    onSuccess() {
      selected.value = [];
      bulkAll.value = false;
      form.reset();
    },
  });
}
const choices = computed(() =>
  form.field === "location_id"
    ? p.tables.locations
    : p.options[form.field === "status" ? "assets" : form.field]
        ?.split(",")
        .map((name) => ({ id: name, name })),
);
</script>
<template>
  <article class="card list">
    <div class="row tools wrap">
      <Search /><input
        type="search"
        v-model="q"
        placeholder="Find by asset, serial or location"
        aria-label="Find asset"
        :disabled="tree"
      />
      <select v-model="category" aria-label="Category" :disabled="tree">
        <option value="">All categories</option>
        <option
          v-for="c in p.pages.categories ||
          new Set(assets.map((a) => a.category).filter(Boolean))"
        >
          {{ c }}
        </option>
      </select>
      <select v-model="status" aria-label="Asset status" :disabled="tree">
        <option value="">All statuses</option>
        <option v-for="s in p.options.assets.split(',')">{{ s }}</option>
      </select>
      <button class="outline" @click="hierarchy">
        <component :is="tree ? List : Network" />{{
          tree ? "List" : "Hierarchy"
        }}
      </button>
      <button class="outline" v-if="manager" @click="upload = !upload">
        <Upload />Import
      </button>
      <button class="outline" :disabled="busy" @click="exportAll">
        <Download />CSV
      </button>
    </div>
    <div v-if="upload" class="import">
      <div class="row wrap">
        <h2>Import assets</h2>
        <button @click="template">Download template</button>
      </div>
      <p>
        CSV or Excel (.xlsx) · First sheet · Up to 5,000 assets. UK, US and ISO
        dates and amounts such as 1,250.00 are accepted. Files from
        <b>CSV</b> export can be imported here or at another site. New locations
        are created. References only link parents within the file, and every
        asset gets a new AST number.
      </p>
      <label
        >Source file<input type="file" accept=".csv,.xlsx" @change="parse"
      /></label>
      <p class="danger" v-if="issue">{{ issue }}</p>
      <p class="danger" v-for="msg in batch.errors" role="alert">{{ msg }}</p>
      <label v-if="askOrder && batch.rows.length"
        >Dates such as 01/02/2024 are written as<select v-model="order">
          <option value="dmy">day/month/year</option>
          <option value="mdy">month/day/year</option>
        </select></label
      >
      <div v-if="batch.rows.length" class="scroll preview">
        <table>
          <tr>
            <th v-for="k in headers">{{ k }}</th>
          </tr>
          <tr v-for="r in batch.rows.slice(0, 50)">
            <td v-for="k in headers">{{ r[k] }}</td>
          </tr>
        </table>
      </div>
      <p v-if="batch.rows.length > 50">
        Showing the first 50 of {{ batch.rows.length }} rows.
      </p>
      <button
        class="primary"
        v-if="batch.rows.length"
        :disabled="batch.processing"
        @click="importRows()"
      >
        Import {{ batch.rows.length }} assets
      </button>
      <div class="row wrap" v-if="batch.errors.duplicates">
        <button
          class="outline"
          :disabled="batch.processing"
          @click="importRows('skip')"
        >
          Skip assets already here
        </button>
        <button :disabled="batch.processing" @click="importRows('add')">
          Add them again
        </button>
      </div>
    </div>
    <div class="row wrap" v-if="selected.length || bulkAll">
      <strong>{{ bulkAll ? total : selected.length }} selected</strong>
      <button
        v-if="!bulkAll && total > selected.length && !tree"
        @click="
          server ? (bulkAll = true) : (selected = visible.map((a) => a.id))
        "
      >
        Select all {{ total }} matching assets
      </button>
      <select
        v-model="form.field"
        @change="form.value = ''"
        aria-label="Change field"
      >
        <option
          v-for="k in [
            'criticality',
            'condition',
            'category',
            'location_id',
            'status',
          ]"
          :value="k"
        >
          {{ k.replace("_id", "") }}
        </option>
      </select>
      <select v-if="choices" v-model="form.value" aria-label="New value">
        <option value="">Choose value</option>
        <option v-for="x in choices" :value="x.id">{{ x.name }}</option></select
      ><input v-else v-model="form.value" placeholder="Category" />
      <span v-if="form.value === 'Retired'">Retiring pauses PPM plans.</span>
      <button
        class="primary"
        @click="bulk"
        :disabled="busy || !form.value || form.processing"
      >
        Apply changes</button
      ><button
        @click="
          selected = [];
          bulkAll = false;
        "
      >
        Clear
      </button>
      <p class="danger" v-for="msg in form.errors">{{ msg }}</p>
    </div>
    <div v-else class="row wrap">
      <strong>{{ total }} {{ tree ? "visible items" : "assets" }}</strong
      ><button
        v-if="tree"
        @click="
          server
            ? ((allBranches = !allBranches), (expanded = []))
            : (expanded = expanded.length ? [] : assets.map((x) => x.id))
        "
      >
        {{
          (server ? allBranches : expanded.length)
            ? "Collapse all"
            : "Expand all"
        }}
      </button>
      <button v-else @click="warranty = !warranty">
        <ShieldAlert />{{
          warranty
            ? "Clear warranty filter"
            : "Expired or due within 30 days · " +
              (p.pages.expiring ?? assets.filter(expiring).length)
        }}
      </button>
    </div>
    <div class="scroll">
      <table class="stack">
        <thead>
          <tr>
            <th v-if="manager">
              <label class="tick"
                ><input
                  type="checkbox"
                  aria-label="Select page"
                  :disabled="bulkAll || busy"
                  :checked="
                    bulkAll ||
                    (slice.length > 0 &&
                      slice.every((a) => selected.includes(a.id)))
                  "
                  @change="
                    selected = $event.target.checked
                      ? slice.map((a) => a.id)
                      : []
                  "
              /></label>
            </th>
            <th>Asset</th>
            <th>Location</th>
            <th>Serial number</th>
            <th>Condition</th>
            <th>Criticality</th>
            <th>Status</th>
            <th aria-label="Open asset" />
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="a in slice"
            :key="a.id"
            @click="$emit('open', a)"
            tabindex="0"
            @keydown.enter.self="$emit('open', a)"
          >
            <td v-if="manager" class="pick" @click.stop>
              <label class="tick"
                ><input
                  type="checkbox"
                  :value="a.id"
                  :aria-label="'Select ' + a.name"
                  v-if="!bulkAll"
                  v-model="selected" /><input
                  v-else
                  type="checkbox"
                  checked
                  disabled
                  aria-label="Included in all matching assets"
              /></label>
            </td>
            <td style="max-width: none">
              <div
                class="identity"
                :style="{ paddingLeft: (a.depth || 0) * 20 + 'px' }"
              >
                <button
                  v-if="a.branch && !allBranches"
                  @click.stop="
                    expanded = expanded.includes(a.id)
                      ? expanded.filter((id) => id !== a.id)
                      : [...expanded, a.id]
                  "
                  aria-label="Toggle components"
                >
                  <component
                    :is="expanded.includes(a.id) ? ChevronDown : ChevronRight"
                  />
                </button>
                <Boxes v-else />
                <div>
                  <strong>{{ a.name }}</strong><small
                    >{{ refno(a.id) }}
                    {{ a.category ? " · " + a.category : "" }}</small
                  >
                </div>
              </div>
            </td>
            <td data-label="Location" :class="{ blank: !a.location_id }">
              {{ locationName(a) }}
            </td>
            <td data-label="Serial number" :class="{ blank: !a.serial }">
              {{ a.serial || "—" }}
            </td>
            <td data-label="Condition" :class="{ blank: !a.condition }">
              {{ a.condition || "—" }}
            </td>
            <td data-label="Criticality">{{ a.criticality }}</td>
            <td data-label="Status">
              <span
                class="pill"
                :class="
                  a.status === 'Operational'
                    ? 'teal'
                    : a.status === 'Out of service'
                      ? 'red'
                      : 'grey'
                "
                >{{ a.status }}</span
              >
            </td>
            <td><ChevronRight /></td>
          </tr>
        </tbody>
      </table>
    </div>
    <p class="empty" v-if="!slice.length">No matching assets</p>
    <div class="row" v-if="server">
      <button
        :disabled="server.number <= 1 || busy"
        @click="
          selected = [];
          fetchPage(server.number - 1);
        "
      >
        Previous
      </button>
      Page {{ server.number }} of {{ server.last }}
      <button
        :disabled="server.number >= server.last || busy"
        @click="
          selected = [];
          fetchPage(server.number + 1);
        "
      >
        Next
      </button>
    </div>
    <div class="row" v-else-if="visible.length > 20">
      <button :disabled="page === 1" @click="page--">Previous</button>Page
      {{ page }} of {{ Math.ceil(visible.length / 20)
      }}<button :disabled="page * 20 >= visible.length" @click="page++">
        Next
      </button>
    </div>
  </article>
</template>
<style scoped>
.wrap {
  flex-wrap: wrap;
}
.tools input {
  min-width: 180px;
}
.identity {
  display: flex;
  align-items: center;
  gap: 12px;
}
.identity > svg {
  color: var(--accent);
}
.import {
  padding: 16px 24px;
  background: var(--bg);
}
.preview {
  max-height: 220px;
  margin-bottom: 10px;
}
input[type="checkbox"] {
  accent-color: var(--accent);
  width: 18px;
  height: 18px;
}
</style>
