<script setup>
import { useForm, router } from "@inertiajs/vue3";
import { ref } from "vue";
const reset = ref(false);
const props = defineProps(["challenge", "installed", "recovered", "source"]);
const form = useForm({
  email: "",
  password: "",
  otp: "",
  reset_code: "",
  password_confirmation: "",
});
function submit() {
  if (reset.value)
    return form
      .transform((x) => x)
      .post("/reset", {
        onSuccess: () => {
          reset.value = false;
          form.reset();
        },
      });
  form
    .transform((data) =>
      props.challenge
        ? { otp: data.otp }
        : { email: data.email, password: data.password },
    )
    .post(props.challenge ? "/challenge" : "/login", {
      onFinish: () => form.reset("password", "otp"),
    });
}
</script>
<template>
  <main class="login">
    <form @submit.prevent="submit">
      <div class="brand">
        <img :src="'/mark.svg'" alt="" />JDOSS <small>CMMS</small>
      </div>
      <template v-if="challenge">
        <h1>Verify sign-in</h1>
        <p>Enter your authenticator code or a one-time recovery code.</p>
        <label
          >Verification code<input
            v-model="form.otp"
            required
            autocomplete="one-time-code"
            maxlength="64"
        /></label>
      </template>
      <template v-else
        ><h1>{{ reset ? "Reset password" : "Sign in" }}</h1>
        <p v-if="recovered">Password changed. Sign in again.</p>
        <label v-if="reset"
          >One-time password reset code from your account or administrator<input
            required
            v-model="form.reset_code"
        /></label>
        <p>
          {{
            installed
              ? "Installation complete. Sign in with your administrator account."
              : "Access your maintenance workspace."
          }}
        </p>
        <label
          >Email address<input
            v-model="form.email"
            type="email"
            required
            autocomplete="username"
        /></label>
        <label
          >{{ reset ? "New password" : "Password"
          }}<input
            v-model="form.password"
            type="password"
            required
            :autocomplete="reset ? 'new-password' : 'current-password'"
        /></label>
      </template>
      <label v-if="reset"
        >Confirm new password<input
          type="password"
          autocomplete="new-password"
          required
          v-model="form.password_confirmation"
      /></label>
      <p class="danger" role="alert">{{ Object.values(form.errors)[0] }}</p>
      <button class="primary" :disabled="form.processing">
        {{ reset ? "Reset password" : challenge ? "Verify" : "Sign in →" }}
      </button>
      <button
        v-if="challenge"
        type="button"
        @click="router.post('/challenge/cancel')"
      >
        Back to sign in
      </button>
      <button
        type="button"
        v-if="!challenge"
        @click="
          reset = !reset;
          form.reset('password', 'password_confirmation', 'reset_code');
          form.clearErrors();
        "
      >
        {{ reset ? "Back to sign in" : "Forgot password?" }}
      </button>
      <footer>
        JD Open Source Software ·
        <a :href="source" target="_blank" rel="noopener">Source code</a>
      </footer>
    </form>
  </main>
</template>
