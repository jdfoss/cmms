<script setup>
import { watch, computed, ref, onMounted, onBeforeUnmount } from "vue";
import { router } from "@inertiajs/vue3";
const props = defineProps(["p", "show"]);
const owner = props.p.user.id,
  site = props.p.site;
const key = "jdoss-field-" + owner + "-" + site;
const online = ref(navigator.onLine),
  busy = ref(false),
  message = ref("");
const t = computed(() => props.p.tables);
const assigned = computed(() =>
  t.value.orders.filter(
    (x) =>
      !x.completed_at &&
      x.status !== "Cancelled" &&
      (x.assignee === owner ||
        t.value.order_team.some(
          (a) => a.user_id === owner && a.order_id === x.id,
        )),
  ),
);
const id = ref(assigned.value[0]?.id),
  note = ref("");
watch(assigned, (list) => {
  if (!list.some((j) => j.id === id.value)) id.value = list[0]?.id;
});
const job = computed(() => assigned.value.find((x) => x.id === id.value));
const asset = computed(() =>
  t.value.assets.find((x) => x.id === job.value?.asset_id),
);
const tasks = computed(() =>
  t.value.order_tasks.filter((x) => x.order_id === id.value),
);
const queue = ref([]);
function load() {
  try {
    queue.value = JSON.parse(localStorage.getItem(key) || "[]");
  } catch {
    message.value = "Browser storage is unavailable. Use online work orders.";
  }
}
function persist(items) {
  try {
    localStorage.setItem(key, JSON.stringify(items));
    queue.value = items;
    return true;
  } catch {
    message.value =
      "Could not save. Check device storage or choose a smaller image.";
    return false;
  }
}
function discard(operation) {
  load();
  persist(queue.value.filter((x) => x.operation !== operation));
}
function add(action, data, order = id.value) {
  load();
  if (!crypto.randomUUID) {
    message.value = "Use HTTPS or localhost for offline work.";
    return false;
  }
  if (
    !persist([
      ...queue.value,
      { action, operation: crypto.randomUUID(), order, owner, ...data },
    ])
  )
    return false;
  message.value = "Saved on this device";
  sync();
  return true;
}
async function photo(event) {
  const file = event.target.files[0],
    order = id.value;
  if (!file) return;
  try {
    if (
      !["image/png", "image/jpeg", "image/webp"].includes(file.type) ||
      file.size > 32000000
    )
      throw Error();
    const bitmap = await createImageBitmap(file);
    const canvas = document.createElement("canvas");
    const ratio = Math.min(1, 1800 / Math.max(bitmap.width, bitmap.height));
    canvas.width = Math.max(1, Math.round(bitmap.width * ratio));
    canvas.height = Math.max(1, Math.round(bitmap.height * ratio));
    canvas
      .getContext("2d")
      .drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close();
    for (const quality of [0.86, 0.7, 0.5, 0.35]) {
      const image = canvas.toDataURL("image/jpeg", quality);
      if (image.length < 2700000 && image.startsWith("data:image/jpeg")) {
        add("file", { image, caption: file.name.slice(-150) }, order);
        event.target.value = "";
        return;
      }
    }
    throw Error();
  } catch {
    message.value =
      "Cannot resize this photo. Choose a JPEG, PNG or WebP up to 32 MB.";
  }
}
async function enableOffline() {
  try {
    await navigator.serviceWorker.register("/sw.js");
    await navigator.serviceWorker.ready;
    localStorage.setItem(
      "jdoss-offline",
      JSON.stringify({ owner, site, orders: assigned.value.map((x) => x.id) }),
    );
    message.value =
      "Saved this page of job numbers. Open the home page offline to add notes.";
  } catch {
    message.value = "Offline notes require HTTPS and browser storage.";
  }
}
function forget() {
  localStorage.removeItem("jdoss-offline");
  message.value = "Saved job numbers cleared.";
}
let retry;
async function sync() {
  online.value = navigator.onLine;
  if (!online.value || busy.value) return;
  load();
  if (!queue.value.length) return;
  busy.value = true;
  let count = 0,
    failed = 0;
  try {
    for (const change of [...queue.value]) {
      const { order, image, ...data } = change;
      const body = new FormData();
      for (const [k, v] of Object.entries(data)) body.append(k, v);
      if (image)
        body.append(
          "file",
          await (await fetch(image)).blob(),
          change.caption || "photo.jpg",
        );
      const token = document.cookie
        .split("; ")
        .find((x) => x.startsWith("XSRF-TOKEN="))
        ?.slice(11);
      const response = await fetch("/field/" + site + "/" + order, {
        method: "POST",
        body,
        headers: {
          Accept: "application/json",
          "X-XSRF-TOKEN": decodeURIComponent(token || ""),
        },
      });
      if (response.status === 204) {
        discard(change.operation);
        count++;
      } else {
        failed++;
        message.value =
          response.status === 503
            ? "The server is busy with other photos. Yours is safe here and will be retried shortly."
            : response.status === 409
              ? "Order or checklist changed. Review the latest job before discarding or re-entering the change."
              : response.status === 419 || response.status === 401
                ? "Sign in again to sync."
                : response.status === 422
                  ? (await response.json().catch(() => ({}))).message ||
                    "The server refused this update. Check it and try again."
                  : "Sync blocked. Check your assignment and permit.";
        if (response.status === 503) {
          clearTimeout(retry);
          retry = setTimeout(sync, 15000);
        }
      }
    }
    if (!failed) message.value = "Synced " + count + " updates";
  } catch {
    message.value = "Connection unavailable. Updates remain on this device.";
  } finally {
    busy.value = false;
    if (count || failed) router.reload({ preserveScroll: true });
  }
}
function refresh(e) {
  if (e.key === key) load();
}
onMounted(() => {
  load();
  sync();
  window.addEventListener("online", sync);
  window.addEventListener("offline", sync);
  window.addEventListener("storage", refresh);
});
onBeforeUnmount(() => {
  clearTimeout(retry);
  window.removeEventListener("online", sync);
  window.removeEventListener("offline", sync);
  window.removeEventListener("storage", refresh);
});
</script>
<template>
  <article class="card module" v-if="show">
    <div class="row">
      <h2>Field updates</h2>
      <span
        >{{ online ? "Online" : "Offline" }} · {{ queue.length }} pending</span
      ><button class="outline" :disabled="busy || !online" @click="sync">
        Sync now
      </button>
    </div>
    <p>
      Use one tab on a private device. Offline access stores employee, site and
      job numbers here.
      <button @click="enableOffline">Save assignments for offline notes</button>
      <button @click="forget">Forget job numbers</button>
      Pending notes and photos remain in this browser until sent or discarded.
    </p>
    <label v-if="assigned.length"
      >Assigned work<select v-search :disabled="!!note" v-model="id">
        <option v-for="x in assigned" :value="x.id">
          WO-{{ x.id }} · {{ x.name }}
        </option>
      </select></label
    >
    <template v-if="job">
      <p>
        {{ asset?.name }} {{ asset?.serial }} · Due {{ job.due }} ·
        {{ job.notes }}
      </p>
      <p
        v-for="x in t.permits.filter(
          (x) => x.order_id === id && x.status !== 'Superseded',
        )"
      >
        Permit {{ x.status }} through {{ x.valid_until }} · {{ x.hazards }} ·
        {{ x.controls }} · {{ x.ppe }} · {{ x.isolation }}
      </p>
      <div class="row" v-for="x in tasks">
        <span>{{ x.name }}</span><button
          class="outline"
          :disabled="
            job.status !== 'In progress' ||
            t.permits.some(
              (x) =>
                x.order_id === job.id &&
                x.status !== 'Superseded' &&
                (x.status !== 'Issued' || x.valid_until < props.p.today),
            ) ||
            busy ||
            !!x.done_by ||
            queue.some((q) => q.item === x.id)
          "
          @click="add('tick', { item: x.id, done: 1, revision: x.revision })"
        >
          {{ x.done_by ? "Complete" : "Mark complete" }}
        </button>
      </div>
      <div class="fields">
        <label>Field note<textarea v-model="note" maxlength="3000" /></label>
        <button
          class="primary"
          :disabled="!note.trim() || busy"
          @click="add('note', { body: note }) && (note = '')"
        >
          Save field note</button
        ><label
          >Photo · auto-resize<input
            :disabled="busy"
            type="file"
            accept="image/jpeg,image/png,image/webp"
            capture="environment"
            @change="photo"
        /></label>
      </div>
    </template>
    <p v-else>No assigned open work selected.</p>
    <p role="status">{{ busy ? "Syncing…" : message }}</p>
    <div class="row" v-for="x in queue">
      <span
        >WO-{{ x.order }} ·
        {{ x.body || x.caption || "Complete item #" + x.item }}</span
      ><button class="outline" :disabled="busy" @click="discard(x.operation)">
        Discard
      </button>
    </div>
    <details>
      <summary>Connected applications · {{ t.connections.length }}</summary>
      <div class="row" v-for="x in t.connections">
        <span
          >{{ x.client || "Personal token" }} ·
          {{ x.tools || "All enabled tools" }} · expires
          {{ x.expires.slice(0, 16) }}</span
        ><button
          class="outline"
          @click="router.post('/connections/' + x.id + '/revoke')"
        >
          Revoke
        </button>
      </div>
    </details>
  </article>
</template>
