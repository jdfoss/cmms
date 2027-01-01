<script setup>
import { useForm } from "@inertiajs/vue3";
import { ref } from "vue";
import Health from "./Health.vue";
const props = defineProps(["checks", "zones"]);
const step = ref(props.checks ? 1 : 0);
const key = useForm({ setup_code: "" });
const f = useForm({
  org: "",
  name: "",
  timezone: "UTC",
  admin: "",
  email: "",
  password: "",
  password_confirmation: "",
  second_signoff: false,
});
const steps = [
  "Unlock setup",
  "System checks",
  "Organisation",
  "Administrator",
];
function next() {
  if (step.value === 0)
    key.post("/install/unlock", {
      onSuccess: () => (step.value = 1),
      onFinish: () => key.reset(),
    });
  else if (step.value < 3) step.value++;
  else
    f.post("/install", {
      onFinish: () => f.reset("password", "password_confirmation"),
    });
}
</script>
<template>
  <main class="setup">
    <div class="brand">
      <img :src="'/mark.svg'" alt="" />JDOSS <small>CMMS</small>
    </div>
    <section class="card">
      <small>INSTALLATION · {{ step + 1 }} OF 4</small>
      <div class="progress">
        <div v-for="(_, i) in steps" :class="{ done: i <= step }"></div>
      </div>
      <h1>{{ steps[step] }}</h1>
      <form @submit.prevent="next">
        <template v-if="!checks">
          <p>
            Enter the one-time code from the server terminal. It expires after
            30 minutes.
          </p>
          <label
            >Setup code<input
              type="password"
              required
              autocomplete="off"
              v-model="key.setup_code"
          /></label>
        </template>
        <template v-else-if="step === 1">
          <p>
            Check the connected server before creating the first account. Review
            amber items before external use.
          </p>
          <Health :checks="checks" />
        </template>
        <template v-else-if="step === 2">
          <label
            >Organisation name<input v-model="f.org" required maxlength="160"
          /></label>
          <label
            >First site<input v-model="f.name" required maxlength="160"
          /></label>
          <label
            >Planning and security time zone<select v-model="f.timezone">
              <option v-for="z in zones">{{ z }}</option>
            </select></label
          >
          <p>
            You can change the time zone and choose a currency in Organisation
            after installation. Configure optional connections on the server.
          </p>
        </template>
        <template v-else>
          <p>{{ f.org }} · {{ f.name }} · {{ f.timezone }}</p>
          <label
            >Full name<input v-model="f.admin" required maxlength="120"
          /></label>
          <label
            >Email address<input
              type="email"
              v-model="f.email"
              required
              autocomplete="username"
          /></label>
          <label
            >Password · 12–72 characters<input
              type="password"
              v-model="f.password"
              required
              minlength="12"
              maxlength="72"
              autocomplete="new-password"
          /></label>
          <label
            >Confirm password<input
              type="password"
              v-model="f.password_confirmation"
              required
              autocomplete="new-password"
          /></label>
          <label class="check"
            ><input type="checkbox" v-model="f.second_signoff" /><span
              >A different manager must close completed work. Leave this off if
              you are the only manager. You can turn it on later.</span
            ></label
          >
          <p>
            Creating this account permanently closes the installation wizard.
          </p>
        </template>
        <p
          role="alert"
          class="danger"
          v-for="e in { ...key.errors, ...f.errors }"
        >
          {{ e }}
        </p>
        <div class="actions">
          <button v-if="step > 1" type="button" @click="step--">Back</button>
          <button
            class="primary"
            :disabled="
              key.processing ||
              f.processing ||
              checks?.some((x) => x[2] === false)
            "
          >
            {{
              step === 3
                ? "Complete installation"
                : step === 0
                  ? "Unlock"
                  : "Continue"
            }}
          </button>
        </div>
      </form>
    </section>
  </main>
</template>
<style scoped>
.setup {
  max-width: 580px;
  padding: 30px 14px;
  margin: auto;
}
.brand {
  color: var(--text);
  margin: 0 0 20px;
}
.card {
  padding: clamp(18px, 5vw, 36px);
}
p {
  color: var(--sub);
  line-height: 1.6;
}
.progress {
  display: flex;
  gap: 6px;
  margin: 12px 0 24px;
}
.progress div {
  height: 5px;
  background: var(--line);
  flex: 1;
  border-radius: 4px;
}
.progress .done {
  background: var(--accent);
}
label {
  min-width: 0;
  grid-template-columns: minmax(0, 1fr);
}
.check {
  grid-template-columns: auto minmax(0, 1fr);
  align-items: start;
}
.actions {
  justify-content: space-between;
  margin-top: 22px;
}
.primary {
  margin-left: auto;
}
</style>
