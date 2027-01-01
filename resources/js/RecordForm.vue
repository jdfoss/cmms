<script setup>
import { X } from "lucide-vue-next";
// The create, edit and completion form for every record type.
defineProps([
  "p",
  "type",
  "row",
  "form",
  "fields",
  "specs",
  "manager",
  "label",
  "options",
  "remote",
]);
defineEmits(["save", "cancel"]);
const clean = (k) => k.replace("?", "");
</script>
<template>
  <form @submit.prevent="$emit('save')">
    <p v-if="type === 'users'">
      The employee must change this temporary password at first sign-in.
    </p>

    <p v-if="type === 'downtime'">
      Leave the end blank for an ongoing breakdown. Enter times in
      {{ p.settings.timezone }}.
    </p>
    <label
      v-if="type === 'plans' && row.review_required && form.status === 'Paused'"
      ><input type="checkbox" v-model="form.acknowledge" />Reviewed · keep this
      plan paused and clear warning</label
    >
    <p v-if="type === 'plans'">
      Fixed schedules follow the due date. Floating schedules restart after
      completion. For yearly service, choose 12 months.
    </p>
    <p v-if="type === 'triggers'">
      Match the reading name and unit exactly. An empty repeat increment pauses
      the rule after the first matching reading.
    </p>
    <div :class="{ assetform: type === 'assets' }">
      <label
        v-for="raw in fields.filter(
          (k) =>
            k !== 'specifications?' &&
            !(
              type === 'downtime' &&
              row.id &&
              !manager &&
              clean(k) !== 'ended'
            ),
        )"
        :key="raw"
        >{{ label(clean(raw)) }}{{ raw.includes("?") ? "" : " *" }}
        <select
          v-if="options(clean(raw))"
          v-search="remote(p.links[clean(raw)])"
          v-model="form[clean(raw)]"
          :required="!raw.includes('?')"
        >
          <option value="">Select…</option>
          <option v-for="o in options(clean(raw))" :value="o.id">
            {{ o.name }}
          </option>
        </select>
        <textarea
          v-else-if="['resolution', 'notes?', 'notes', 'steps'].includes(raw)"
          rows="3"
          v-model="form[clean(raw)]"
        ></textarea>
        <input
          v-else-if="raw === 'file'"
          type="file"
          @change="form.file = $event.target.files[0]"
        />
        <input
          v-else
          :type="
            {
              due: 'date',
              started: 'datetime-local',
              ended: 'datetime-local',
              password: 'password',
              email: 'email',
            }[clean(raw)] ||
            ([
              'induction',
              'commissioned',
              'retired',
              'warranty_until',
              'replace_on',
            ].includes(clean(raw))
              ? 'date'
              : 'text')
          "
          v-model="form[clean(raw)]"
          :required="!raw.includes('?')"
        />
      </label>
    </div>
    <label v-if="type === 'requests'"
      >Fault photo (optional)<input
        type="file"
        accept="image/png,image/jpeg,image/webp"
        @change="form.photo = $event.target.files[0]"
    /></label>
    <template v-if="type === 'purchases'">
      <label
        >Quoted unit price (defaults to catalogue)<input
          v-model="form.unit_cost"
          type="number"
          min="0"
          step=".01"
      /></label>
      <fieldset v-for="(line, i) in form.lines">
        <legend>Line {{ i + 2 }}</legend>
        <label
          >Part<select
            required
            v-search="remote('parts')"
            v-model="line.part_id"
          >
            <option v-for="part in p.tables.parts" :value="part.id">
              {{ part.name }}
            </option>
          </select></label
        >
        <label
          >Quantity<input required type="number" min="1" v-model="line.units"
        /></label>
        <label
          >Unit price<input
            required
            type="number"
            step=".01"
            min="0"
            v-model="line.unit_cost"
        /></label>
        <button type="button" @click="form.lines.splice(i, 1)">
          Remove line
        </button>
      </fieldset>
      <button
        type="button"
        @click="form.lines.push({ part_id: '', units: 1, unit_cost: '' })"
      >
        Add purchase line
      </button></template
    >
    <label v-if="type === 'purchases' && p.user.role === 'Admin'"
      ><input type="checkbox" v-model="form.request_approval" /> Request another
      manager’s approval</label
    >
    <template v-if="type === 'assets'">
      <p v-if="form.status === 'Retired'" class="danger">
        Retiring pauses maintenance plans. Reactivate them manually after
        recommissioning.
      </p>
      <div class="row">
        <h2>Technical specifications</h2>
        <button
          type="button"
          class="outline"
          @click="specs.push({ name: '', value: '' })"
        >
          Add field
        </button>
      </div>
      <div class="row" v-for="(s, i) in specs">
        <input
          required
          aria-label="Field name"
          v-model="s.name"
          placeholder="Power"
        /><input
          required
          aria-label="Field value"
          v-model="s.value"
          placeholder="15 kW"
        /><button
          type="button"
          aria-label="Remove field"
          @click="specs.splice(i, 1)"
        >
          <X />
        </button>
      </div>
    </template>
    <div class="actions">
      <button type="button" class="outline" @click="$emit('cancel')">
        Cancel</button
      ><button class="primary" :disabled="form.processing">Save</button>
    </div>
  </form>
</template>
