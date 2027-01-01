<script setup>
import { removeUpload } from "./remove";
const Field = defineAsyncComponent(() => import("./Field.vue"));
const Intelligence = defineAsyncComponent(() => import("./Intelligence.vue"));
const Management = defineAsyncComponent(() => import("./Management.vue"));
const Stores = defineAsyncComponent(() => import("./Stores.vue"));
import Forecast from "./Forecast.vue";
import WorkExecution from "./WorkExecution.vue";
import AssetRegister from "./AssetRegister.vue";
import AssetDetail from "./AssetDetail.vue";
import { defineAsyncComponent } from "vue";
const ResourcePlanner = defineAsyncComponent(
  () => import("./ResourcePlanner.vue"),
);
import Downtime from "./Downtime.vue";

import { clock, localTime } from "./planning";
import { sendFaultPhoto } from "./photos";
import Planner from "./Planner.vue";
import { nextTick, computed, ref, watch, onUnmounted } from "vue";
import { useDialogBack } from "./dialogHistory";
import { router, useForm } from "@inertiajs/vue3";
import QR from "qrcode";

import {
  Inbox,
  Building2,
  Plus,
  Search,
  Menu,
  ChevronRight,
  Settings,
  LogOut,
  Moon,
  Sun,
  Download,
  X,
} from "lucide-vue-next";
import Alerts from "./Alerts.vue";
import Dashboard from "./Dashboard.vue";
import RecordForm from "./RecordForm.vue";
import { color, icons, names, sections, singular, titles } from "./labels";
const p = defineProps([
  "tables",
  "inventory",
  "settings",
  "summary",
  "pages",
  "alerts",
  "user",
  "sites",
  "org",
  "site",
  "can",
  "fields",
  "links",
  "options",
  "today",
  "flash",
  "photoFor",
  "hidesVisitors",
  "source",
  "importColumns",
]);
const headings = titles(p.settings.timezone);
const label = (k) =>
  headings[k]?.replace(
    "£",
    p.settings.currency === "GBP" ? "£" : p.settings.currency,
  ) ||
  k
    .replace("_id", "")
    .replaceAll("_", " ")
    .replace(/^./, (s) => s.toUpperCase());
const req = p.user.role === "Requester",
  manager = ["Admin", "Manager"].includes(p.user.role);
const initial = new URLSearchParams(location.search);
const sort = ref(initial.get("sort") || "id"),
  dir = ref(initial.get("dir") || "desc");
function orderBy(k) {
  dir.value = sort.value === k && dir.value === "asc" ? "desc" : "asc";
  sort.value = k;
  load();
}
// Phones show cards instead of column headings, so sorting needs its own list.
const phoneSorts = {
  "id desc": "Newest first",
  "id asc": "Oldest first",
  "due asc": "Due date",
  "priority asc": "Priority",
  "status asc": "Status",
  "name asc": "Name",
  "asset_id asc": "Asset",
  "assignee asc": "Assigned to",
};
function dismiss() {
  if (!modal.value || !canDismiss()) return;
  modal.value = "";
  if (
    type.value === "orders" &&
    new URLSearchParams(location.search).has("job")
  )
    load();
}
const firstView = initial.get("view");
const page = ref(
    req
      ? "requests"
      : Object.hasOwn(names, firstView) &&
          (Array.isArray(p.tables[firstView]) ||
            ["planner", "board", "mine", "reports"].includes(firstView))
        ? firstView
        : "dashboard",
  ),
  menu = ref(false),
  query = ref(initial.get("pick") === "1" ? "" : initial.get("search") || ""),
  filter = ref(initial.get("state") || ""),
  modal = ref(""),
  type = ref(""),
  row = ref({}),
  form = ref(),
  qr = ref(""),
  toast = ref(""),
  dark = ref(localStorage.dark === "1");
watch(
  dark,
  (v) => {
    localStorage.dark = v ? "1" : "0";
    document.body.classList.toggle("dark", v);
  },
  { immediate: true },
);
const allowed = (k) =>
  (!!p.tables[k] && (k != "users" || p.user.role === "Admin")) ||
  (!req && ["dashboard", "mine", "planner", "reports", "board"].includes(k));
const table = computed(() =>
  ["dashboard", "mine", "planner", "board"].includes(page.value)
    ? "orders"
    : page.value,
);
const jobs = computed(() => p.tables.orders || []),
  active = computed(() =>
    jobs.value.filter((j) => !j.completed_at && j.status !== "Cancelled"),
  );

const low = computed(
  () => p.tables.parts?.filter((r) => r.available <= r.minimum) || [],
);
const money = (n) =>
  Number(n).toLocaleString("en-GB", {
    style: "currency",
    currency: p.settings.currency,
  });
const initials = (n) =>
  n
    ?.split(" ")
    .map((v) => v[0])
    .join("")
    .slice(0, 2);
const refno = (t, id) =>
  (({
    orders: "WO-",
    assets: "AST-",
    plans: "PPM-",
    requests: "SR-",
    purchases: "PO-",
  })[t] || "#") + String(id).padStart(4, "0");
function show(k, v) {
  if (["started", "ended"].includes(k) && v)
    return localInput(v).replace("T", " ");
  if (k === "ended" && !v) return "Ongoing";
  if (v == null || v === "") return "—";
  if (p.links[k] || k === "actor")
    return (
      p.tables[p.links[k] || "users"]?.find((x) => x.id == v)?.name || "#" + v
    );
  if (k === "due") return v.slice(0, 10);
  if (k.endsWith("_at")) return localInput(v).replace("T", " ");
  if (["price", "cost", "budget"].includes(k)) return money(v);
  if (k === "active") return v ? "Active" : "Disabled";
  if (typeof v === "boolean") return v ? "Yes" : "No";
  return String(v);
}
const lossFilters = ref({});
const rows = computed(() => {
  let a = p.tables[table.value] || [];
  if (["dashboard", "planner", "board"].includes(page.value)) a = active.value;
  if (page.value === "mine")
    a = active.value.filter(
      (r) =>
        r.assignee === p.user.id ||
        p.tables.order_team.some(
          (m) => m.order_id === r.id && m.user_id === p.user.id,
        ),
    );
  if (
    registry.value ||
    ["orders", "requests", "readings", "movements"].includes(table.value)
  )
    return a;
  return a.filter(
    (r) =>
      (!filter.value ||
        (filter.value === "Overdue"
          ? r.due < p.today && !r.completed_at
          : filter.value === "Active" && table.value === "orders"
            ? !r.completed_at
            : filter.value === "Low stock"
              ? r.available <= r.minimum
              : r.status === filter.value)) &&
      (!query.value ||
        [refno(table.value, r.id), ...Object.keys(r).map((k) => show(k, r[k]))]
          .join(" ")
          .toLowerCase()
          .includes(query.value.toLowerCase())),
  );
});
const columns = computed(() =>
  (
    ({
      orders: "name asset_id priority status assignee due",
      assets: req ? "name" : "name location_id serial criticality status",
      downtime: "name asset_id classification cause started ended",
      plans: "name asset_id cadence frequency interval_unit due status",
      procedures: "name revision estimate",
      triggers: "name asset_id meter unit threshold status",
      parts: manager
        ? "name sku bin quantity reserved available minimum price"
        : "name sku bin quantity reserved available minimum",
      events: "entity record action actor created_at",
      users: "name email role active",
      movements: "part_id amount job_id notes created_at",
      requests: "name asset_id priority status created_at",
      purchases:
        "group_id name supplier_id part_id units unit_cost received amount_paid status due",
    })[table.value] ||
    p.fields[table.value]
      ?.replaceAll("?", "")
      .replace(" file", "")
      .split(" ")
      .slice(0, 5)
      .join(" ") ||
    "name"
  ).split(" "),
);
const reports = computed(() => {
  const m = p.summary;
  return [
    ["Completed work orders", m.finished],
    ["Overdue work orders", m.late],
    [
      "PPM on time (generated, due)",
      m.ppm ? Math.round((100 * m.timely) / m.ppm) + "%" : "—",
    ],
    ["Labour hours", Number(m.hours).toFixed(2)],
    ["Low stock items", p.inventory?.low],
    ["Downtime (asset hours)", Number(p.tables.lossHours || 0).toFixed(2)],
    ...(manager
      ? [
          ["Stock value", money(p.inventory.value)],
          ["Completed job costs incl. net stock", money(m.cost)],
        ]
      : []),
  ];
});
const picker = computed(
  () =>
    manager &&
    ["parts", "purchases", "projects", "certificates", "movements"].includes(
      page.value,
    ),
);
const paged = computed(
  () =>
    ["orders", "requests", "mine", "planner", "board"].includes(page.value) ||
    picker.value,
);
const batch = computed(
  () => p.pages[page.value === "requests" ? "requests" : "orders"],
);
const jobSearch = ref(
  initial.get("pick") === "1" ? initial.get("search") || "" : "",
);
const notices = ref(p.alerts),
  upgraded = ref(false),
  week = ref(initial.get("week") || p.today),
  registerSearch = ref(initial.get("registerSearch") || "");
const registry = computed(() =>
  p.pages[page.value] &&
  [
    "movements",
    "readings",
    "inspections",
    "downtime",
    "certificates",
    "parts",
  ].includes(page.value)
    ? p.pages[page.value]
    : null,
);
function searchRegister() {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => load(1, { register: 1 }), 300);
}
const correction = ref(""),
  explanation = ref("");
let opener = null,
  pushed = false;
const touched = ref(false);
let returning = false;
let assetList = null;
function restoreList() {
  if (!assetList) return;
  const fields = assetList;
  assetList = null;
  if (page.value === "assets") load(1, fields);
}
function canDismiss() {
  return (
    !(form.value?.isDirty || explanation.value.trim() || touched.value) ||
    confirm("Discard your unsaved changes?")
  );
}
function pushDialog() {
  history.pushState({ ...history.state, jobOverlay: true }, "", location.href);
  pushed = true;
}
// The page behind is inert. Wrap here so Tab never leaves the dialog.
function keepFocus(event) {
  const stops = [
    ...event.currentTarget.querySelectorAll(
      "a[href],button,input,select,textarea,summary,[tabindex='0']",
    ),
  ].filter((x) => !x.disabled && x.getClientRects().length);
  const edge = event.shiftKey ? stops[0] : stops.at(-1);
  if (
    document.activeElement === edge ||
    (document.activeElement === event.currentTarget && event.shiftKey)
  ) {
    event.preventDefault();
    (event.shiftKey ? stops.at(-1) : stops[0])?.focus();
  }
}
function returnFocus() {
  const trigger = opener;
  requestAnimationFrame(() => {
    if (!document.querySelector(".dialog")) {
      const replacement = trigger?.dataset?.record
        ? document.querySelector(
            '[data-record="' + trigger.dataset.record + '"]',
          )
        : null;
      (trigger?.isConnected
        ? trigger
        : replacement || document.querySelector("main h1")
      )?.focus();
    }
  });
}
function modalBack(event) {
  if (returning) {
    returning = false;
    event.stopImmediatePropagation();
    returnFocus();
    restoreList();
    return;
  }
  if (!pushed) return;
  event.stopImmediatePropagation();
  pushed = false;
  if (!canDismiss()) {
    pushDialog();
    return;
  }
  modal.value = "";
}
useDialogBack(modalBack);

watch(modal, async (value, previous) => {
  correction.value = "";
  explanation.value = "";
  if (value) {
    touched.value = false;
    if (!previous) {
      opener = document.activeElement;
      pushDialog();
    }
    await nextTick();
    document.querySelector(".dialog")?.focus();
  } else {
    await nextTick();
    returnFocus();
    if (pushed) {
      pushed = false;
      if (history.state?.jobOverlay) {
        returning = true;
        history.back();
        return;
      }
    }
    restoreList();
  }
});
const localInput = (value) => localTime(value, p.settings.timezone);
function changeWeek(day) {
  week.value = day;
  load();
}

watch(
  () => p.alerts,
  (x) => (notices.value = x),
);
const remaining = ref(null),
  expired = ref(false);
async function stay() {
  const r = await fetch("/session/continue", {
    method: "POST",
    headers: {
      Accept: "application/json",
      "X-XSRF-TOKEN": decodeURIComponent(
        document.cookie
          .split("; ")
          .find((x) => x.startsWith("XSRF-TOKEN="))
          ?.slice(11) || "",
      ),
    },
  });
  if (r.ok) remaining.value = null;
  else expired.value = true;
}
let noticeTimer, searchTimer;
noticeTimer = setInterval(async () => {
  if (document.hidden) return;
  try {
    const r = await fetch("/alerts/" + p.site, {
      headers: { Accept: "application/json" },
    });
    if (r.status === 401) {
      expired.value = true;
      return;
    }
    if (r.ok) {
      const payload = await r.json();
      remaining.value = payload.remaining;
      upgraded.value = payload.version !== p.alerts?.version;
      notices.value = payload;
    }
  } catch {
    /* Keep the last known counts during offline field work. */
  }
}, 30000);
onUnmounted(() => {
  clearInterval(noticeTimer);
  clearTimeout(searchTimer);
});
function params(n = 1) {
  return {
    site: p.site,
    view: page.value,
    sort: sort.value,
    dir: dir.value,
    pick: picker.value ? 1 : 0,
    batch: n,
    week: page.value === "planner" ? week.value : undefined,
    ...(page.value === "downtime" ? lossFilters.value : {}),
    registerSearch: registry.value ? registerSearch.value : undefined,
    search: picker.value ? jobSearch.value : query.value,
    state: filter.value,
  };
}
function load(n = 1, extra = {}, success = () => {}) {
  clearTimeout(searchTimer);
  router.get(
    "/",
    { ...params(n), ...extra },
    {
      preserveState: true,
      preserveScroll: true,
      replace: true,
      onSuccess: success,
    },
  );
}
watch(
  () => (picker.value ? jobSearch.value : [query.value, filter.value]),
  () => {
    if (!paged.value) return;
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => load(), 250);
  },
  { flush: "sync" },
);
function correct() {
  const t = type.value,
    id = row.value.id;
  const description =
    t === "orders"
      ? "Cancel this order, stop timers and release reservations"
      : t === "requests"
        ? "Reject this request"
        : "Cancel all the listed unused jobs";
  if (!correction.value) {
    correction.value = description;
    explanation.value = "";
    nextTick(() => document.querySelector("#decision")?.focus());
    return;
  }
  const reason = explanation.value;
  if (!reason?.trim()) return;
  if (correction.value === "Reopen work") {
    form.value.transform(() => ({ reason }));
    submit("Reopen");
    return;
  }
  form.value
    .transform(() => ({ reason, ids: unused.value.map((x) => x.id) }))
    .post("/correct/" + p.site + "/" + t + "/" + id, {
      preserveScroll: true,
      onSuccess: () => {
        modal.value = "";
      },
      onFinish: () => form.value.transform((x) => x),
    });
}
const unused = ref([]);
async function preview() {
  const id = row.value.id;
  const r = await fetch("/unused/" + p.site + "/" + id, {
    headers: { Accept: "application/json" },
  });
  if (!r.ok)
    return form.value.setError(
      "reason",
      "Refresh the plan and confirm it is paused.",
    );
  const data = await r.json();
  if (row.value.id === id && type.value === "plans") unused.value = data;
  if (!data.length)
    form.value.setError("reason", "No unused orders to cancel.");
}
const pendingView = ref(false);
let transition = 0;
function go(k, f = "") {
  clearTimeout(searchTimer);
  registerSearch.value = "";
  page.value = k;
  filter.value = f;
  query.value = "";
  modal.value = "";
  menu.value = false;
  jobSearch.value = "";
  clearTimeout(searchTimer);
  const current = ++transition;
  pendingView.value = true;
  router.get("/", params(), {
    preserveState: false,
    replace: false,
    onFinish: () => {
      if (current === transition) pendingView.value = false;
    },
  });
  window.scrollTo(0, 0);
}
function detail(t, r, loaded = false) {
  unused.value = [];
  if (
    t === "assets" &&
    !loaded &&
    !req &&
    Number(new URLSearchParams(location.search).get("equipment")) !== r.id
  ) {
    if (page.value === "assets" && p.pages.large?.assets && !assetList) {
      const fields = new URLSearchParams(location.search);
      fields.delete("equipment");
      fields.delete("asset");
      assetList = Object.fromEntries(fields);
    }
    load(1, { equipment: r.id, view: "assets", search: "", state: "" }, () => {
      const found = p.tables.assets.find((x) => x.id === r.id);
      if (found) detail("assets", found, true);
    });
    return;
  }
  if (t === "orders" && !p.tables.orders.some((x) => x.id === r.id)) {
    load(1, { job: r.id }, () => {
      const found = p.tables.orders.find((x) => x.id === r.id);
      if (found) detail("orders", found);
    });
    return;
  }
  if (t === "orders") r = p.tables.orders.find((x) => x.id === r.id);

  type.value = t;
  row.value = r;
  modal.value = "detail";
  form.value = useForm({});
  qr.value = "";
  if (t === "assets")
    QR.toDataURL(location.origin + "/asset/" + r.id).then(
      (s) => (qr.value = s),
    );
}
const linked = p.tables.orders?.find((x) => x.id == initial.get("job"));
if (linked) setTimeout(() => detail("orders", linked));
const target = p.tables.assets?.find(
  (x) => x.id == new URLSearchParams(location.search).get("asset"),
);
if (target) setTimeout(() => detail("assets", target), 0);
const keys = computed(() =>
  modal.value === "complete"
    ? manager
      ? ["hours", "cost?", "resolution", "failure_mode?", "root_cause?"]
      : ["hours", "resolution", "failure_mode?", "root_cause?"]
    : p.fields[type.value]
        ?.split(" ")
        .filter((s) => !row.value.id || s !== "file") || [],
);
const clean = (k) => k.replace("?", "");
const options = (k) =>
  p.links[k]
    ? p.tables[p.links[k]]?.filter((x) =>
        k === "assignee"
          ? x.active && x.role !== "Requester"
          : k !== "parent_id" || x.id !== row.value.id,
      ) || []
    : p.options[k === "status" ? type.value : k]
        ?.split(",")
        .map((name) => ({ name, id: name }));
const remote = (t) =>
  p.pages.large?.[t] ? { type: t, site: p.site, items: p.tables[t] } : null;
const specs = ref([]);
function edit(t, r = {}, mode = "edit") {
  if (mode === "complete")
    r = {
      ...r,
      hours: (
        p.tables.order_time
          .filter((e) => e.order_id === r.id)
          .reduce((s, e) => s + Number(e.minutes), 0) / 60
      ).toFixed(2),
    };
  specs.value = Object.entries(r.specifications || {}).map(([name, value]) => ({
    name,
    value,
  }));
  type.value = t;
  row.value = r;
  modal.value = mode;
  form.value = useForm(
    Object.fromEntries(
      keys.value.map((raw) => {
        const k = clean(raw);
        return [
          k,
          (["started", "ended"].includes(k) && r[k]
            ? localInput(r[k])
            : r[k]) ??
            (raw.includes("?")
              ? ""
              : ((options(k) ? "" : undefined) ??
                ({ due: p.today, lead_days: 7, frequency: 30 }[k] || ""))),
        ];
      }),
    ),
  );
  if (r.id && mode === "edit")
    form.value = useForm({
      ...form.value.data(),
      ...(t === "plans" ? { acknowledge: false } : {}),
      edit_version: r.edit_version,
    });
  if (t === "requests")
    form.value = useForm({ ...form.value.data(), photo: null });
  if (t === "purchases")
    form.value = useForm({
      ...form.value.data(),
      request_approval: false,
      lines: [],
      unit_cost: "",
    });
}
let toastTimer;
function notify(text, time = 2400) {
  clearTimeout(toastTimer);
  toast.value = text;
  toastTimer = setTimeout(() => (toast.value = ""), time);
}
const faultPhoto = useForm({ photo: null });
function addPhoto(event) {
  faultPhoto.photo = event.target.files[0];
  if (!faultPhoto.photo) return;
  faultPhoto.post("/fault-photo/" + p.site + "/" + row.value.id, {
    preserveScroll: true,
    onSuccess: () => {
      touched.value = false;
      row.value =
        p.tables.requests.find((x) => x.id === row.value.id) || row.value;
      notify("Photo added");
    },
  });
}
const MFA_NOTICE = "jdoss-mfa-notice";
const mfaNotice = ref(
  p.user.role === "Admin" &&
    p.settings.mfa_policy === "optional" &&
    Date.now() - Number(localStorage.getItem(MFA_NOTICE) || 0) > 30 * 86400000,
);
function hideMfaNotice() {
  localStorage.setItem(MFA_NOTICE, String(Date.now()));
  mfaNotice.value = false;
}
function submit(action = "") {
  const id = row.value.id,
    t = type.value,
    photo = form.value.photo;
  if (t === "assets") {
    const pairs = specs.value.map((s) => [s.name.trim(), s.value]);
    if (
      pairs.some(([k]) => !k) ||
      new Set(pairs.map(([k]) => k)).size !== pairs.length
    )
      return form.value.setError(
        "specifications",
        "Enter a unique name for every field.",
      );
    form.value.specifications = Object.fromEntries(pairs);
  }
  if (t === "users" && id)
    form.value.transform((data) => ({
      ...data,
      edit_version: row.value.edit_version,
    }));
  if (t === "orders" && !id && row.value.follow_up_of)
    form.value.transform((data) => ({
      ...data,
      follow_up_of: row.value.follow_up_of,
    }));
  form.value.post(
    action
      ? "/action/" + p.site + "/" + t + "/" + id + "/" + action
      : "/save/" + p.site + "/" + t + (id ? "/" + id : ""),
    {
      preserveScroll: true,
      onSuccess: () => {
        const job =
          t === "orders" &&
          ["Start", "Resume"].includes(action) &&
          p.tables.orders.find((x) => x.id === id);
        // Keep a started job open. The timer and checklist come next.
        if (job) {
          touched.value = false;
          row.value = job;
          nextTick(() => document.querySelector(".dialog")?.focus());
        } else modal.value = "";
        // The server was busy with other photos. Send this one in the background.
        if (t === "requests" && p.photoFor && photo) {
          const fault = p.photoFor;
          notify(p.flash, 150000);
          sendFaultPhoto(p.site, fault, photo).then((problem) => {
            notify(
              problem
                ? refno("requests", fault) +
                    " is saved without its photo. " +
                    problem +
                    " Open it in Service requests to try again."
                : "Photo added to " + refno("requests", fault),
              problem ? 15000 : 4000,
            );
            if (!problem && !modal.value) router.reload();
          });
          return;
        }
        const important =
          p.flash?.includes("without its photo") ||
          p.flash?.startsWith("Only one person");
        notify(important ? p.flash : "Changes saved", important ? 15000 : 2400);
      },
    },
  );
}
const actions = computed(() => {
  const r = row.value;
  return type.value === "orders"
    ? {
        Open: ["Start"],
        "In progress": ["Pause", "Complete"],
        "On hold": ["Resume"],
        Completed:
          manager &&
          !(p.settings.second_signoff && r.completed_by === p.user.id)
            ? ["Close"]
            : [],
      }[r.status] || []
    : manager && type.value === "requests" && r.status === "Submitted"
      ? ["convert"]
      : manager && type.value === "purchases" && r.status === "Ordered"
        ? ["receive"]
        : type.value === "users" && r.id !== p.user.id
          ? ["toggle"]
          : [];
});
function csv(custom) {
  if (
    !Array.isArray(custom) &&
    (registry.value || ["orders", "requests"].includes(table.value))
  ) {
    location.href =
      "/download/" +
      p.site +
      "/" +
      table.value +
      "?" +
      new URLSearchParams(params());
    return;
  }
  const lines = Array.isArray(custom)
    ? custom
    : page.value === "reports"
      ? reports.value
      : [
          columns.value.map(label),
          ...rows.value.map((r) => columns.value.map((k) => show(k, r[k]))),
        ];
  const a = document.createElement("a");
  a.href = URL.createObjectURL(
    new Blob(
      [
        lines
          .map((l) =>
            l
              .map(
                (x) =>
                  '"' +
                  String(x)
                    .replace(/^(?!-\d+(?:\.\d+)?$)\s*[=+@-]/, "'$&")
                    .replaceAll('"', '""') +
                  '"',
              )
              .join(","),
          )
          .join("\r\n"),
      ],
      { type: "text/csv" },
    ),
  );
  a.download = page.value + ".csv";
  a.click();
  URL.revokeObjectURL(a.href);
}
</script>
<template>
  <div
    class="shell"
    :class="{ myJobs: page === 'mine' }"
    @keydown.esc="
      dismiss();
      menu = false;
    "
  >
    <div
      v-if="expired || (remaining !== null && remaining <= 300)"
      role="alert"
      class="idle-warning"
    >
      <template v-if="expired"
        >Session expired. Copy any unsaved text before
        <a href="/login">signing in again</a>.</template
      >
      <template v-else
        >Idle sign-out in {{ Math.ceil(remaining / 60) }} minutes.
        <button class="primary" @click="stay">Stay signed in</button></template
      >
    </div>
    <div v-if="menu" class="shade" @click="menu = false"></div>
    <aside :class="{ shown: menu }" :inert="!!modal">
      <div class="brand">
        <img alt="" :src="'/mark.svg'" /> JDOSS <small>CMMS</small>
      </div>
      <nav>
        <template v-for="(items, section) in sections"
          ><template v-if="items.some(allowed)">
            <div class="nav-section">{{ section }}</div>
            <button
              v-for="k in items.filter(allowed)"
              :class="{ selected: k === page }"
              @click="go(k)"
            >
              <component :is="icons[Object.keys(names).indexOf(k)]" />{{
                k === "plans" ? "PPM schedules" : names[k]
              }}<em v-if="k === 'orders'">{{ summary.active }}</em>
            </button>
          </template></template
        >
      </nav>
      <div class="profile">
        <b class="avatar">{{ initials(user.name) }}</b>
        <div>
          {{ user.name }}<small>{{ user.role }}</small>
        </div>
        <a
          style="color: inherit"
          href="/account"
          title="Account and administration"
          aria-label="Account and administration"
          ><Settings /></a
        ><button title="Sign out" @click="router.post('/logout')">
          <LogOut />
        </button>
      </div>
      <a class="source" :href="source" target="_blank" rel="noopener"
        >Free software · AGPL-3.0 source</a
      >
    </aside>
    <main class="workspace" :inert="!!modal">
      <header>
        <button class="mobile" aria-label="Menu" @click="menu = true">
          <Menu /></button
        ><Building2 /><strong>{{ org }}</strong
        ><ChevronRight /><select
          aria-label="Site"
          :value="site"
          @change="router.get('/', { site: $event.target.value })"
        >
          <option v-for="s in sites" :value="s.id">{{ s.name }}</option>
        </select>
        <button class="theme" title="Toggle theme" @click="dark = !dark">
          <Sun v-if="dark" /><Moon v-else />
        </button>
        <button class="outline" @click="edit('requests')">
          <Inbox /> Report fault
        </button>
      </header>
      <p v-if="pendingView" aria-live="polite">Loading {{ names[page] }}…</p>
      <section v-else>
        <div class="heading">
          <div>
            <h1 tabindex="-1">{{ names[page] }}</h1>
            <p v-if="page === 'dashboard'">
              {{
                new Date(today).toLocaleDateString("en-GB", {
                  weekday: "long",
                  day: "numeric",
                  month: "long",
                  year: "numeric",
                  timeZone: "UTC",
                })
              }}
            </p>
          </div>
          <button
            v-if="can.includes(table)"
            class="primary"
            @click="edit(table)"
          >
            <Plus />New
            {{
              singular[table] || names[table].toLowerCase().replace(/s$/, "")
            }}
          </button>
        </div>
        <div v-if="mfaNotice && page === 'dashboard'" class="notice">
          <span
            >Administrator accounts are not required to use MFA.
            <a href="/account">Review the policy in Organisation</a></span
          ><button @click="hideMfaNotice">Dismiss for 30 days</button>
        </div>
        <p v-if="hidesVisitors && page === 'dashboard'" class="notice danger">
          Everyone appears to come from one address, so strangers and staff
          share the same sign-in limits. Set TRUSTED_PROXIES as described in the
          operations guide.
        </p>
        <a v-if="upgraded" href="/" class="danger"
          >An update is ready. Save your work and reload.</a
        >
        <Alerts
          v-if="notices"
          :p="p"
          :notices="notices"
          :page="page"
          :req="req"
          @go="go"
        />
        <div
          v-if="paged"
          class="row pagination"
          style="flex-wrap: wrap; margin: 12px 0"
        >
          <input
            v-if="picker"
            aria-label="Find open job"
            placeholder="Find open job…"
            v-model="jobSearch"
          />
          <input
            v-else-if="['planner', 'board'].includes(page)"
            aria-label="Search all jobs"
            placeholder="Search all jobs…"
            v-model="query"
          />
          <small
            >{{
              page === "planner"
                ? "Unscheduled"
                : page === "requests"
                  ? "Requests"
                  : "Work orders"
            }}
            · {{ batch.count }} results · Page {{ batch.number }} of
            {{ batch.last }}</small
          >
          <button
            class="outline"
            v-if="batch.number > 1"
            @click="load(batch.number - 1)"
          >
            Previous page
          </button>
          <button
            class="outline"
            v-if="batch.number < batch.last"
            @click="load(batch.number + 1)"
          >
            Next page
          </button>
        </div>
        <div class="row tools" v-if="registry">
          <button
            v-if="filter"
            @click="
              filter = '';
              load();
            "
          >
            Clear {{ filter }}</button
          ><input
            type="search"
            v-model="registerSearch"
            aria-label="Search register"
            placeholder="Search register…"
            @input="searchRegister"
          />
          <button
            v-if="registry.number > 1"
            @click="load(1, { register: registry.number - 1 })"
          >
            Previous
          </button>
          <button class="outline" @click="csv"><Download />CSV</button>
          <button v-if="page === 'parts'" @click="go('parts', 'Low stock')">
            Low stock · {{ p.inventory.low }}
          </button>
          <span
            >{{ registry.count }} records · {{ registry.number }} /
            {{ registry.last }}</span
          >
          <button
            v-if="registry.number < registry.last"
            @click="load(1, { register: registry.number + 1 })"
          >
            Next
          </button>
        </div>
        <Dashboard v-if="page === 'dashboard'" :p="p" @go="go" />

        <Downtime
          v-if="page === 'downtime'"
          :p="p"
          @filter="
            lossFilters = $event;
            searchRegister();
          "
        />
        <Management
          v-if="
            manager &&
            [
              'projects',
              'certificates',
              'contractors',
              'competencies',
            ].includes(page)
          "
          :key="page"
          :page="page"
          :p="p"
          @open="detail"
        />
        <Stores
          v-if="manager && ['parts', 'purchases'].includes(page)"
          :key="page"
          :p="p"
          :page="page"
          @low="go('parts', 'Low stock')"
          @buy="edit('purchases', $event)"
        />
        <Forecast v-if="page === 'plans' && manager" :p="p" />
        <Intelligence
          v-if="page === 'reports'"
          :p="p"
          @export="csv"
          @open="detail"
        />
        <template v-if="page === 'reports'"
          ><div class="row">
            <h2>Site totals · all time</h2>
            <button class="outline" @click="csv"><Download />CSV</button>
          </div>
          <div class="stats">
            <div class="card" v-for="[k, v] in reports">
              <div>
                {{ k }}<strong>{{ v }}</strong>
              </div>
            </div>
          </div></template
        >
        <ResourcePlanner
          :week="week"
          @week="changeWeek"
          v-else-if="page === 'planner' && manager"
          :p="p"
          :orders="active"
          @open="detail('orders', $event)"
        />
        <Planner
          :week="week"
          @week="changeWeek"
          :zone="settings.timezone"
          v-else-if="page === 'planner' || page === 'board'"
          :orders="active"
          :users="tables.users"
          :today="today"
          :board="page === 'board'"
          @open="detail('orders', $event)"
        />
        <AssetRegister
          v-else-if="page === 'assets' && !req"
          :p="p"
          :manager="manager"
          :initial="filter"
          @register="
            (fields, done) =>
              router.get(
                '/',
                { site: p.site, view: 'assets', ...fields },
                {
                  preserveState: true,
                  preserveScroll: true,
                  replace: true,
                  onFinish: done,
                },
              )
          "
          @open="detail('assets', $event)"
        />
        <article class="card list" v-else>
          <div class="row" v-if="page === 'dashboard'">
            <h2>Upcoming & overdue work</h2>
            <button @click="go('orders', 'Active')">
              View all <ChevronRight />
            </button>
          </div>
          <div class="row tools" v-else-if="!registry">
            <Search /><input
              v-model="query"
              placeholder="Search records…"
              aria-label="Search"
            /><select
              v-model="filter"
              aria-label="Filter records"
              v-if="
                ['requests', 'orders'].includes(table) ||
                tables[table]?.some((x) => x.status) ||
                table === 'parts'
              "
            >
              <option value="">All records</option>
              <option
                v-for="s in new Set([
                  ...(table === 'orders'
                    ? [
                        'Active',
                        'Overdue',
                        ...(manager ? ['Reassign'] : []),
                        'Open',
                        'In progress',
                        'On hold',
                        'Completed',
                        'Closed',
                        'Cancelled',
                      ]
                    : table === 'requests'
                      ? [
                          'Submitted',
                          'Updates',
                          'Emergency',
                          'Accepted',
                          'Completed',
                          'Resolved',
                          'Rejected',
                          'Cancelled',
                        ]
                      : table === 'parts'
                        ? ['Low stock']
                        : []),
                  ...tables[table].map((x) => x.status).filter(Boolean),
                ])"
              >
                {{ s }}
              </option></select
            ><button class="outline" @click="csv"><Download />CSV</button>
          </div>
          <div class="phone-jobs" v-if="page === 'mine'">
            <button v-for="r in rows" @click="detail('orders', r)">
              <strong>{{ r.name }}</strong><span
                >{{ r.priority }} · {{ r.status }} · Due {{ r.due }}</span
              >
            </button>
          </div>
          <label
            class="phone-sort"
            v-if="table === 'orders' && page === 'orders'"
            >Sort by<select
              :value="sort + ' ' + dir"
              @change="
                [sort, dir] = $event.target.value.split(' ');
                load();
              "
            >
              <option v-for="(text, value) in phoneSorts" :value="value">
                {{ text }}
              </option>
              <option
                v-if="!phoneSorts[sort + ' ' + dir]"
                :value="sort + ' ' + dir"
              >
                {{ label(sort) }}
              </option>
            </select></label
          >
          <div class="scroll" :class="{ desktopJobs: page === 'mine' }">
            <table class="stack">
              <thead>
                <tr>
                  <th
                    v-for="k in columns"
                    :aria-sort="
                      table === 'orders' && sort === k
                        ? dir === 'asc'
                          ? 'ascending'
                          : 'descending'
                        : undefined
                    "
                  >
                    <button
                      type="button"
                      v-if="table === 'orders'"
                      @click="orderBy(k)"
                    >
                      {{ label(k) }}
                      {{
                        sort === k ? (dir === "asc" ? "↑" : "↓") : "↕"
                      }}</button
                    ><template v-else>{{ label(k) }}</template>
                  </th>
                  <th aria-label="Open record"></th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="r in rows.slice(
                    0,
                    page === 'dashboard' ? 6 : undefined,
                  )"
                  :key="r.id"
                  tabindex="0"
                  :data-record="table + '-' + r.id"
                  @keydown.enter="detail(table, r)"
                  @click="
                    $event.currentTarget.focus();
                    detail(table, r);
                  "
                >
                  <td
                    v-for="k in columns"
                    :data-label="k === 'name' ? null : label(k)"
                    :class="{ blank: r[k] == null || r[k] === '' }"
                  >
                    <template v-if="k === 'name'"
                      ><strong>{{ r.name }}</strong
                      ><small
                        >{{ refno(table, r.id)
                        }}<template v-if="r.planned_day">
                          · {{ r.planned_day }} {{ clock(r.start_minute) }}
                          {{ settings.timezone }}</template
                        ></small
                      ></template
                    >
                    <span
                      v-else-if="
                        ['priority', 'status', 'criticality'].includes(k)
                      "
                      class="pill"
                      :class="color(r[k])"
                      >{{ r[k] }}</span
                    >
                    <span v-else-if="k === 'assignee'"
                      ><b v-if="r[k]" class="avatar">{{
                        initials(show(k, r[k]))
                      }}</b
                      >{{ show(k, r[k]) }}</span
                    >
                    <span
                      v-else
                      :class="{
                        danger:
                          (k === 'due' &&
                            r.due < today &&
                            !r.completed_at &&
                            r.status !== 'Cancelled') ||
                          (k === 'quantity' && r.available <= r.minimum),
                      }"
                      >{{ show(k, r[k]) }}</span
                    >
                  </td>
                  <td><ChevronRight /></td>
                </tr>
              </tbody>
            </table>
          </div>
          <p v-if="!rows.length" class="empty">No matching records</p>
        </article>
      </section>
      <Field
        v-if="!req"
        :key="site"
        :p="p"
        :show="!pendingView && page === 'mine'"
      />
    </main>
    <div v-if="toast" class="toast" role="status">{{ toast }}</div>
    <div class="overlay" v-if="modal">
      <div
        class="dialog"
        @input="touched = true"
        @keydown.tab="keepFocus"
        :class="{
          wide:
            (type === 'assets' && !req) ||
            (type === 'orders' && modal === 'detail'),
        }"
        tabindex="-1"
        role="dialog"
        :aria-label="modal + ' ' + type"
        aria-modal="true"
      >
        <div class="row">
          <h2>
            {{
              modal === "detail"
                ? refno(type, row.id)
                : modal === "complete"
                  ? "Complete work order"
                  : (row.id ? "Edit " : "New ") +
                    (singular[type] ||
                      names[type].toLowerCase().replace(/s$/, ""))
            }}
          </h2>
          <a
            v-if="type === 'orders' && modal === 'detail'"
            :href="'/?site=' + site + '&view=orders&job=' + row.id"
            >Job link</a
          >
          <button @click="dismiss" aria-label="Dismiss"><X /></button>
        </div>
        <p class="danger" v-for="err in form.errors">{{ err }}</p>
        <form v-if="correction" @submit.prevent="correct">
          <h3>{{ correction }}</h3>
          <label
            >Reason<textarea
              id="decision"
              required
              maxlength="500"
              v-model="explanation"
            />
          </label>
          <button type="button" @click="correction = ''">Keep unchanged</button>
          <button class="primary" :disabled="form.processing">Confirm</button>
        </form>
        <div v-if="type === 'requests' && row.attachment">
          <img
            class="preview-photo"
            alt="Fault photograph"
            :src="'/image/requests/' + row.id"
          /><button v-if="manager" @click="removeUpload('requests', row.id)">
            Delete photo
          </button>
        </div>
        <button
          v-if="
            manager &&
            type === 'orders' &&
            row.status === 'Completed' &&
            !correction
          "
          class="outline"
          @click="correction = 'Reopen work'"
        >
          Reopen work
        </button>
        <label
          v-if="
            type === 'requests' &&
            modal === 'detail' &&
            !row.attachment &&
            row.status === 'Submitted' &&
            (manager || row.reporter === user.id)
          "
          >{{ faultPhoto.processing ? "Adding photo…" : "Add a photo"
          }}<input
            type="file"
            accept="image/png,image/jpeg,image/webp"
            :disabled="faultPhoto.processing"
            @change="addPhoto"
          /><span class="danger" v-for="e in faultPhoto.errors">{{ e }}</span>
        </label>
        <p
          v-if="
            manager &&
            modal === 'detail' &&
            type === 'orders' &&
            row.status === 'Completed' &&
            settings.second_signoff &&
            row.completed_by === user.id
          "
        >
          You completed this job, so a different manager or administrator must
          close it.
          {{
            notices?.closers
              ? "Nobody else at this site can. Ask an administrator to add a manager or turn this rule off in Organisation."
              : "An administrator can change this rule in Organisation."
          }}
        </p>
        <AssetDetail
          @saved="touched = false"
          v-if="modal === 'detail' && type === 'assets' && !req"
          :key="row.id"
          :p="p"
          :asset="tables.assets.find((a) => a.id === row.id) || row"
          :manager="manager"
          :qr="qr"
          @edit="edit"
          @open="detail"
          @close="modal = ''"
          @batch="
            load($event, {
              equipment: row.id,
              view: 'assets',
              search: '',
              state: '',
            })
          "
        />
        <template v-else-if="modal === 'detail'"
          ><h1>{{ row.name }}</h1>
          <button
            v-if="type === 'orders' && actions.includes('Start')"
            class="primary quick-start"
            :disabled="form.processing"
            @click="submit('Start')"
          >
            Start
          </button>
          <WorkExecution
            @saved="touched = false"
            v-if="type === 'orders'"
            :key="row.id"
            :p="p"
            :job="row"
            :manager="manager"
            @open="
              detail(
                'orders',
                tables.orders.find((o) => o.id === $event),
              )
            "
            @follow="
              edit('orders', {
                asset_id: row.asset_id,
                follow_up_of: row.id,
                name: 'Follow up · ' + row.name,
              })
            "
          />
          <dl v-else>
            <template v-for="(v, k) in row"
              ><template
                v-if="
                  v != null &&
                  !['name', 'id', 'site_id', 'edit_version'].includes(k)
                "
                ><dt>{{ label(k) }}</dt>
                <dd>{{ show(k, v) }}</dd></template
              ></template
            >
          </dl>
          <img v-if="qr" :src="qr" width="150" alt="Asset QR code" />
          <template v-if="type === 'assets'"
            ><button
              class="link"
              v-for="o in tables.orders?.filter((o) => o.asset_id === row.id)"
              @click="detail('orders', o)"
            >
              {{ refno("orders", o.id) }} · {{ o.name }} · {{ o.status }}
            </button></template
          >
          <p v-if="row.cancellation_reason">
            Cancelled · {{ row.cancellation_reason }}
          </p>
          <template
            v-if="manager && type === 'plans' && row.status === 'Paused'"
          >
            <button class="outline" @click="preview">Review unused jobs</button>
            <div v-if="unused.length">
              <p>
                Unstarted, unscheduled jobs without recorded work, permits or
                stock commitments. Up to 1,000 per batch.
              </p>
              <div style="max-height: 150px; overflow: auto">
                <p v-for="x in unused">WO-{{ x.id }} · {{ x.due }}</p>
              </div>
              <button
                class="outline"
                :disabled="form.processing"
                @click="correct"
              >
                Cancel {{ unused.length }} listed jobs
              </button>
            </div>
          </template>
          <div class="actions">
            <button
              v-if="
                manager &&
                ((type === 'orders' &&
                  ['Open', 'On hold', 'In progress'].includes(row.status)) ||
                  (type === 'requests' && row.status === 'Submitted'))
              "
              class="outline"
              :disabled="form.processing"
              @click="correct"
            >
              {{ type === "orders" ? "Cancel order" : "Reject request" }}
            </button>
            <button
              v-if="manager && type === 'documents'"
              @click="removeUpload('documents', row.id)"
            >
              Delete document
            </button>
            <a v-if="type === 'documents'" :href="'/document/' + row.id"
              >Download file</a
            >
            <button
              v-if="type === 'assets'"
              class="outline"
              @click="edit('requests', { asset_id: row.id })"
            >
              Report fault
            </button>
            <button
              v-if="
                can.includes(type) &&
                [
                  'orders',
                  'assets',
                  'plans',
                  'procedures',
                  'triggers',
                  'projects',
                  'parts',
                  'locations',
                  'certificates',
                  'suppliers',
                  'contractors',
                  'competencies',
                  'downtime',
                ].includes(type) &&
                !row.completed_at &&
                row.status !== 'Cancelled' &&
                (!['orders', 'downtime'].includes(type) ||
                  manager ||
                  (type === 'downtime' &&
                    row.reported_by === user.id &&
                    !row.ended))
              "
              class="outline"
              @click="edit(type, row)"
            >
              Edit
            </button>
            <button
              v-for="act in actions"
              :class="{ secondaryStart: act === 'Start' }"
              class="primary"
              :disabled="form.processing"
              @click="
                act === 'Complete' ? edit(type, row, 'complete') : submit(act)
              "
            >
              {{
                {
                  convert: "Create work order",
                  receive: "Receive stock",
                  toggle: row.active ? "Disable user" : "Enable user",
                }[act] || act
              }}
            </button>
          </div>
        </template>
        <RecordForm
          v-else
          :key="type + '-' + (row.id || 'new') + '-' + modal"
          :p="p"
          :type="type"
          :row="row"
          :form="form"
          :fields="keys"
          :specs="specs"
          :manager="manager"
          :label="label"
          :options="options"
          :remote="remote"
          @save="submit(modal === 'complete' ? 'Complete' : '')"
          @cancel="modal = ''"
        />
      </div>
    </div>
  </div>
</template>
