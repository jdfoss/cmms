import { router } from "@inertiajs/vue3";
export function removeUpload(table, id) {
  if (confirm("Permanently delete this upload?"))
    router.delete("/upload/" + table + "/" + id, {
      preserveState: false,
      preserveScroll: true,
    });
}
