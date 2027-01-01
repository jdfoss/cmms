import { onUnmounted } from "vue";

// Register before Inertia initialises. On a history traversal the router can
// replace the current component before its own window listener gets called.
let active: ((event: PopStateEvent) => void) | undefined;
window.addEventListener("popstate", (event) => active?.(event));
export function useDialogBack(handler: (event: PopStateEvent) => void) {
  active = handler;
  onUnmounted(() => {
    if (active === handler) active = undefined;
  });
}
