import "./dialogHistory";
import { search } from "./search";
import { createApp, h } from "vue";
import { createInertiaApp } from "@inertiajs/vue3";
import PrimeVue from "primevue/config";
import "@fontsource-variable/inter";
import "./style.css";
import Workspace from "./Workspace.vue";
import Login from "./Login.vue";
import { retryPhotos } from "./photos";
retryPhotos();
createInertiaApp({
  resolve: (name) =>
    name === "Account"
      ? import("./Account.vue")
      : name === "Install"
        ? import("./Install.vue")
        : name === "Login"
          ? Login
          : Workspace,
  setup({ el, App, props, plugin }) {
    createApp({ render: () => h(App, props) })
      .use(plugin)
      .directive("search", search)
      .use(PrimeVue, { unstyled: true })
      .mount(el);
  },
});

// Reject oversized uploads before a proxy can replace the form with a 413 page.
document.addEventListener(
  "change",
  (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || input.type !== "file") return;
    input.setCustomValidity("");
    const limit = input.hasAttribute("capture") ? 32 : 24;
    if ((input.files?.[0]?.size || 0) <= limit * 1024 * 1024) return;
    input.value = "";
    input.setCustomValidity(
      "File too large. Choose a file up to " + limit + " MB.",
    );
    input.reportValidity();
  },
  true,
);
