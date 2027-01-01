// Cache only the public fallback. Never persist requests for site data.
const cacheName = "jdoss-offline-102";
const shell = ["/offline.html", "/offline.js"];
self.addEventListener("install", (e) =>
  e.waitUntil(caches.open(cacheName).then((c) => c.addAll(shell))),
);
self.addEventListener("activate", (e) => e.waitUntil(self.clients.claim()));
self.addEventListener("fetch", (e) => {
  const url = new URL(e.request.url);
  if (url.origin !== location.origin || e.request.method !== "GET") return;
  if (shell.includes(url.pathname))
    e.respondWith(caches.open(cacheName).then((c) => c.match(url.pathname)));
  else if (
    e.request.mode === "navigate" &&
    ["/", "/login"].includes(url.pathname)
  )
    e.respondWith(
      fetch(e.request).catch(() =>
        caches.open(cacheName).then((c) => c.match(shell[0])),
      ),
    );
});
