<script setup>
import { computed, ref, watch } from "vue";
import { router } from "@inertiajs/vue3";
import QR from "qrcode";
import {
  ShieldCheck,
  Users,
  Monitor,
  Activity,
  Building2,
  History,
  ChevronLeft,
} from "lucide-vue-next";
import Health from "./Health.vue";
const p = defineProps([
  "me",
  "restricted",
  "org",
  "people",
  "members",
  "sites",
  "history",
  "sessions",
  "zones",
  "checks",
  "remaining",
  "source",
]);
const admin = computed(() => p.me.role === "Admin" && !p.restricted);
const own = ref({ name: p.me.name, email: p.me.email });
const policy = ref({ ...p.org }),
  identity = ref({}),
  siteNames = ref(Object.fromEntries(p.sites.map((s) => [s.id, s.name])));
function manage(action, values = {}) {
  save(action, {
    person: subject.value,
    version: user(subject.value).edit_version,
    ...values,
  });
}
const groups = computed(() => [
  ["Security", ShieldCheck],
  ["Sessions", Monitor],
  ...(admin.value
    ? [
        ["People", Users],
        ["Organisation", Building2],
        ["System health", Activity],
      ]
    : []),
  ["Security log", History],
]);
const page = ref("Security"),
  password = ref(""),
  replacement = ref(""),
  confirmation = ref(""),
  otp = ref(""),
  codes = ref([]),
  secret = ref(""),
  qr = ref(""),
  message = ref(""),
  error = ref(""),
  busy = ref(false);
const name = ref(p.org.name),
  zone = ref(p.org.timezone);
const user = (id) => p.people.find((x) => x.id === id);
const secured = computed(() => user(p.me.id).secured);
const subject = ref(p.people.find((x) => x.id !== p.me.id)?.id),
  role = ref(""),
  sites = ref([]);
function select() {
  identity.value = {
    name: user(subject.value)?.name,
    email: user(subject.value)?.email,
  };
  role.value = user(subject.value)?.role;
  sites.value = p.members
    .filter((x) => x.user_id === subject.value)
    .map((x) => x.site_id);
}
watch(subject, select, { immediate: true });
const time = (stamp) =>
  new Date(stamp).toLocaleString("en-GB", {
    timeZone: p.org.timezone,
    dateStyle: "medium",
    timeStyle: "short",
  });
function clear() {
  password.value =
    replacement.value =
    confirmation.value =
    otp.value =
    secret.value =
    qr.value =
    message.value =
    error.value =
      "";
}
function go(tab) {
  clear();
  page.value = tab;
}
async function save(action, extra = {}) {
  busy.value = true;
  error.value = message.value = "";
  try {
    const token = document.cookie
      .split("; ")
      .find((x) => x.startsWith("XSRF-TOKEN="))
      ?.slice(11);
    const res = await fetch("/account/" + action, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        "X-XSRF-TOKEN": decodeURIComponent(token || ""),
      },
      body: JSON.stringify({
        current_password: password.value,
        otp: otp.value,
        ...extra,
      }),
    });
    const data = await res.json();
    if (!res.ok)
      throw Error(
        res.status === 429
          ? "Too many attempts. Wait a minute."
          : data.message || "Sign in again.",
      );
    if (action === "enrol") {
      secret.value = data.secret;
      qr.value = await QR.toDataURL(
        "otpauth://totp/JDOSS:" +
          encodeURIComponent(p.me.email) +
          "?secret=" +
          data.secret +
          "&issuer=JDOSS",
        { width: 208 },
      );
    } else {
      clear();
      message.value = data.message;
      codes.value = data.codes || [];
      router.reload({
        preserveScroll: true,
        onSuccess: () => {
          select();
          if (p.restricted) page.value = "Security";
        },
      });
    }
  } catch (e) {
    error.value = e.message;
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <main class="account">
    <div class="top">
      <a v-if="!restricted" href="/"><ChevronLeft />Workspace</a
      ><button v-else @click="router.post('/logout')">Sign out</button
      ><strong>{{ org.name }}</strong>
    </div>
    <h1>{{ admin ? "Account and administration" : "My account" }}</h1>
    <p>{{ me.name }} · {{ me.email }} · {{ me.role }}</p>
    <p role="alert" v-if="restricted">
      {{
        me.must_change
          ? "Change your temporary password before continuing."
          : "Enable two-factor authentication before continuing."
      }}
    </p>
    <div class="layout">
      <div class="tabs">
        <button
          v-for="[label, icon] in restricted ? groups.slice(0, 1) : groups"
          :class="{ chosen: page === label }"
          :disabled="busy || codes.length > 0"
          @click="go(label)"
        >
          <component :is="icon" />{{ label }}
        </button>
      </div>
      <section class="card">
        <h2>{{ page }}</h2>
        <div v-if="codes.length" class="backup">
          <h3>
            {{
              codes.length === 1
                ? "Save the password reset code"
                : "Save your recovery codes"
            }}
          </h3>
          <p>
            Keep these somewhere safe away from this device. Each works once.
            They will disappear when you leave.
          </p>
          <div class="codes">
            <code v-for="c in codes">{{ c }}</code>
          </div>
          <button class="primary" @click="codes = []">I saved my codes</button>
        </div>
        <template v-else>
          <label v-if="!['System health', 'Security log'].includes(page)"
            >Current password<input
              type="password"
              v-model="password"
              autocomplete="current-password"
          /></label>
          <fieldset :disabled="busy">
            <template v-if="page === 'Security'">
              <template v-if="!me.must_change"
                ><div class="line">
                  <button
                    v-if="!restricted"
                    class="outline"
                    @click="save('recovery')"
                  >
                    Generate password reset code
                  </button>
                  <h3>Two-factor authentication</h3>
                  <strong class="badge">{{
                    secured ? "Enabled" : "Off"
                  }}</strong>
                </div>
                <p v-if="secured">
                  Enter a fresh authenticator code or a recovery code to disable
                  protection. {{ remaining }} recovery codes remain.
                </p>
                <p v-else>
                  Use an authenticator app to generate a six-digit code on your
                  device. No email or hosted service is required.
                </p>
                <button
                  v-if="!secured && !secret"
                  class="outline"
                  @click="save('enrol')"
                >
                  Set up authenticator
                </button>
                <template v-else>
                  <div v-if="secret" class="pair">
                    <img :src="qr" alt="Authenticator QR" />
                    <div>
                      Scan with your app or enter this setup key manually.<code
                        >{{ secret }}</code
                      >
                    </div>
                  </div>
                  <label
                    >Verification code<input
                      v-model="otp"
                      autocomplete="one-time-code"
                  /></label>
                  <button
                    class="outline"
                    @click="save(secured ? 'disable' : 'enable')"
                  >
                    {{
                      secured
                        ? "Disable two-factor authentication"
                        : "Confirm and enable"
                    }}
                  </button>
                </template>
                <hr />
              </template>
              <h3>Change password</h3>
              <p>
                Use 12 or more characters (max 72 bytes) with at least seven
                distinct characters and a mix of letters and non-letters, or a
                passphrase of four or more words. Common words and your
                organisation’s name are refused when they make up most of the
                password. Changing your password or two-factor settings revokes
                other sessions and connected applications.
              </p>
              <div class="two">
                <label
                  >New password<input
                    type="password"
                    v-model="replacement"
                    autocomplete="new-password" /></label
                ><label
                  >Confirm new password<input
                    type="password"
                    v-model="confirmation"
                    autocomplete="new-password"
                /></label>
              </div>
              <button
                class="primary"
                @click="
                  save('password', {
                    password: replacement,
                    password_confirmation: confirmation,
                  })
                "
              >
                Change password
              </button>
            </template>
            <template v-if="page === 'Sessions'">
              <p>
                Last activity in {{ org.timezone }}. Revoking a session signs
                that browser out.
              </p>
              <button class="outline" @click="save('disconnect')">
                Revoke my other sessions and tokens
              </button>
              <div class="line" v-for="s in sessions">
                <div>
                  <b>{{ user(s.user_id)?.name }} · {{ s.ip_address }}</b
                  ><small
                    >{{ time(s.last_activity * 1000) }} ·
                    {{ s.user_agent }}</small
                  >
                </div>
                <strong class="badge" v-if="s.current">This device</strong
                ><button
                  v-else
                  class="outline"
                  @click="save('revoke', { ref: s.ref })"
                >
                  Revoke
                </button>
              </div>
            </template>
            <template v-if="page === 'People'">
              <p>
                Use Users in the workspace to create or deactivate accounts.
                Access changes revoke all sessions and connections for the
                selected user.
              </p>
              <template v-if="subject">
                <label>Name<input v-model="identity.name" /></label>
                <label
                  >Email<input v-model="identity.email" type="email"
                /></label>
                <button @click="manage('identity', identity)">
                  Correct employee details
                </button>
                <button @click="manage('unlock')">Unlock account</button>
                <button @click="manage('reset')">
                  Issue password reset code
                </button>
                <label
                  >Employee<select v-model="subject">
                    <option
                      v-for="u in people.filter((u) => u.id !== me.id)"
                      :value="u.id"
                    >
                      {{ u.name }} · {{ u.email }}
                    </option>
                  </select></label
                >
                <p>
                  {{ user(subject).active ? "Active" : "Disabled" }} ·
                  {{
                    user(subject).secured
                      ? "Two-factor authentication enabled"
                      : "Password only"
                  }}
                </p>
                <label
                  >Role<select v-model="role">
                    <option
                      v-for="r in ['Requester', 'Engineer', 'Manager', 'Admin']"
                    >
                      {{ r }}
                    </option>
                  </select></label
                >
                <p>
                  {{
                    {
                      Requester: "Report faults and view own requests.",
                      Engineer: "Carry out assigned work and log maintenance.",
                      Manager: "Manage site operations, planning and costs.",
                      Admin:
                        "Full web access across all sites. Memberships determine connector access.",
                    }[role]
                  }}
                </p>
                <h3>Site memberships</h3>
                <label class="check" v-for="s in p.sites"
                  ><input type="checkbox" :value="s.id" v-model="sites" />{{
                    s.name
                  }}</label
                >
                <button
                  class="primary"
                  :disabled="!sites.length"
                  @click="manage('access', { role, sites })"
                >
                  Save access
                </button>
              </template></template
            >
            <template v-if="page === 'Organisation'">
              <label
                >Organisation name<input v-model="name" maxlength="160"
              /></label>
              <label
                >Planning and security time zone<select v-model="zone">
                  <option v-for="z in zones">{{ z }}</option>
                </select></label
              >
              <p>
                Planning uses local wall time. Existing slots keep their
                displayed times.
              </p>
              <label
                >Currency code<input maxlength="3" v-model="policy.currency"
              /></label>
              <label
                ><input
                  type="checkbox"
                  v-model="policy.second_signoff"
                />Require a different person to close completed work</label
              >
              <p>
                Needs two active people at every site who can close work.
                Managers count where they are members and administrators count
                everywhere. Completed jobs wait under Waiting for sign-off.
              </p>
              <label
                >Require MFA<select v-model="policy.mfa_policy">
                  <option value="optional">Optional</option>
                  <option value="admins">Administrators</option>
                  <option value="all">Everyone</option>
                </select></label
              >
              <p>
                Leave blank to retain indefinitely. Purging and anonymisation
                are permanent.
              </p>
              <label
                >Security log retention (days)<input
                  type="number"
                  min="30"
                  v-model="policy.log_days"
              /></label>
              <label
                >Anonymise disabled accounts after (days)<input
                  type="number"
                  min="30"
                  v-model="policy.personal_days"
              /></label>
              <button
                class="primary"
                @click="
                  save('organisation', {
                    ...policy,
                    version: org.edit_version,
                    name,
                    timezone: zone,
                    currency: policy.currency.toUpperCase(),
                  })
                "
              >
                Save organisation
              </button>
              <div v-for="s in p.sites">
                <label>Site name<input v-model="siteNames[s.id]" /></label
                ><button
                  @click="
                    save('site', {
                      person: s.id,
                      name: siteNames[s.id],
                      version: s.edit_version,
                    })
                  "
                >
                  Rename site
                </button>
              </div>
              <label>Your name<input v-model="own.name" /></label
              ><label>Your email<input v-model="own.email" /></label
              ><button
                @click="
                  save('identity', {
                    person: me.id,
                    version: user(me.id).edit_version,
                    ...own,
                  })
                "
              >
                Update my details
              </button>
            </template>
            <template v-if="page === 'System health'"
              ><p>
                JDOSS CMMS v1.0.6 · Review amber items before deployment.
                <a :href="source" target="_blank" rel="noopener"
                  >Source code (AGPL-3.0)</a
                >
              </p>
              <Health :checks="checks"
            /></template>
            <template v-if="page === 'Security log'">
              <p>Latest 150 events · {{ org.timezone }}</p>
              <div class="line" v-for="x in history">
                <div>
                  <b
                    >{{ x.action
                    }}<template v-if="x.attempts">
                      · {{ x.attempts }}
                      {{ x.attempts === 1 ? "attempt" : "attempts" }} · last
                      from {{ x.address }}</template
                    ></b
                  ><small
                    >{{ user(x.actor)?.name || "System" }}
                    <template v-if="x.subject">
                      · Account
                      {{ user(x.subject)?.name || x.subject }}</template
                    ></small
                  >
                </div>
                <time>{{ time(x.created_at) }}</time>
              </div>
            </template>
          </fieldset></template
        >
        <p class="danger" role="alert" v-if="error">{{ error }}</p>
        <p class="success" role="status" v-if="message">{{ message }}</p>
      </section>
    </div>
  </main>
</template>
<style scoped>
.account {
  max-width: 1050px;
  margin: auto;
  padding: 32px 20px;
}
.top,
.line,
.top a,
.check,
.pair {
  display: flex;
  align-items: center;
  gap: 12px;
}
.top,
.line {
  justify-content: space-between;
}
.top {
  margin-bottom: 32px;
}
.top a {
  text-decoration: none;
  font-weight: 600;
}
.layout {
  display: grid;
  grid-template-columns: 210px minmax(0, 1fr);
  gap: 30px;
  margin-top: 25px;
}
.tabs {
  align-self: start;
  display: block;
}
.tabs button {
  padding: 13px;
  width: 100%;
  border-radius: 9px;
  color: var(--sub);
}
.tabs .chosen {
  background: #d8f4ed;
  color: #065c51;
}
section {
  padding: clamp(16px, 3vw, 32px);
}
fieldset {
  padding: 0;
  border: 0;
  margin: 0;
  min-width: 0;
}
h2,
h3 {
  margin: 0;
}
h3 {
  font-size: 16px;
}
.line {
  margin-top: 14px;
  border-top: 1px solid var(--line);
  padding-top: 18px;
}
.badge,
.success {
  background: #e5f7f3;
  color: #076758;
  padding: 7px 10px;
  font-size: 12px;
  border-radius: 8px;
  white-space: nowrap;
}
p,
small,
time {
  color: var(--sub);
  line-height: 1.6;
  overflow-wrap: anywhere;
}
small {
  display: block;
  margin-top: 5px;
}
time {
  font-size: 12px;
}
hr {
  border: 0;
  border-top: 1px solid var(--line);
  margin: 25px 0;
}
.two,
.codes {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(185px, 1fr));
  gap: 12px;
}
.check input {
  width: auto;
}
code {
  display: block;
  padding: 10px;
  background: var(--bg);
  overflow-wrap: anywhere;
}
.codes {
  margin-bottom: 20px;
}
.danger {
  color: #b42318;
}
.backup {
  margin-top: 18px;
}
label {
  grid-template-columns: minmax(0, 1fr);
}
.pair {
  flex-wrap: wrap;
}
.pair > div {
  flex: 1;
  min-width: 120px;
}
@media (max-width: 700px) {
  .account {
    padding: 18px 12px;
  }
  .layout {
    grid-template-columns: minmax(0, 1fr);
    gap: 12px;
  }
  .tabs {
    display: flex;
    overflow: auto;
  }
  .tabs button {
    white-space: nowrap;
    width: auto;
  }
  .primary,
  .outline {
    white-space: normal;
  }
  .line {
    flex-wrap: wrap;
  }
  .two {
    gap: 0;
  }
  .two label {
    margin: 8px 0;
  }
  .top strong {
    max-width: 55%;
    overflow-wrap: anywhere;
  }
}
</style>
