import { createHash } from "node:crypto";
import { readFileSync } from "node:fs";
const build = createHash("sha256")
  .update(readFileSync("public/build/manifest.json"))
  .digest("hex")
  .slice(0, 16);
import { request } from "playwright";

import assert from "node:assert/strict";
const baseURL = process.env.BASE_URL;
assert.equal(process.env.JDOSS_TEST_ONLY, "yes");
assert.ok(baseURL.startsWith("https://") && process.env.TEST_PASSWORD);

let c;
async function post(path, data) {
  const token = decodeURIComponent(
    (await c.storageState()).cookies.find((x) => x.name === "XSRF-TOKEN").value,
  );
  return c.post(path, {
    data,
    headers: { Accept: "application/json", "X-XSRF-TOKEN": token },
    maxRedirects: 0,
  });
}
for (let i = 0; i < 8; i++) {
  c = await request.newContext({
    baseURL,
    ignoreHTTPSErrors:
      process.env.TEST_LOCAL_CERT === "yes" &&
      new URL(baseURL).hostname === "localhost",
  });
  await c.get("/login");
  if (i === 0) {
    for (let j = 0; j < 7; j++) {
      const failed = await post("/login", {
        email: "unknown@example.test",
        password: "wrong",
      });
      assert.equal(failed.status(), 422);
      if (j === 6)
        assert.match(await failed.text(), /Too many sign-in attempts/);
    }
  }
  const res = await post("/login", {
    email: "admin@example.test",
    password: process.env.TEST_PASSWORD,
  });
  assert.equal(res.status(), 302);
  assert.equal(new URL(res.headers().location).href, baseURL + "/");
  if (i !== 7) await c.dispose();
}
console.log("TLS proxy and shared login checks passed");
async function props(path) {
  let start = Date.now();
  const r = await c.get(path, {
    headers: {
      "X-Inertia": "true",
      "X-Inertia-Version": build,
      Accept: "application/json",
    },
  });
  console.log(path, r.status(), (await r.body()).length, Date.now() - start);
  assert.equal(r.status(), 200);
  return (await r.json()).props;
}

const p = await props("/");
assert.equal(p.pages.orders.count, 20000);
assert.equal(p.tables.orders.length, 40);
assert.ok(JSON.stringify(p).length < 500000);
const r = await props("/?view=orders&search=Scale%20job%2019999");
assert.equal(r.pages.orders.count, 1);
assert.equal((await props("/?view=orders&batch=500")).tables.orders.length, 40);
const today = r.today;
const report = await c.get("/performance/1?from=" + today + "&to=" + today);
assert.equal(report.status(), 200);
assert.equal((await report.json()).open.n, r.summary.active);
console.log("Server reporting matches scope");
const fault = "Urgent fixture " + Date.now();
const created = await post("/save/1/requests", {
  name: fault,
  priority: "Emergency",
});
assert.equal(created.status(), 302);
const urgent = await props("/?view=requests&state=Emergency");
assert.ok(urgent.alerts.emergency > 0);
const ticket = urgent.tables.requests.find((x) => x.name === fault);
assert.ok(ticket);
const rejected = await post("/correct/1/requests/" + ticket.id, {
  reason: "Duplicate test request",
});
assert.equal(rejected.status(), 302);
assert.equal(
  (
    await post("/correct/1/requests/" + ticket.id, { reason: "Again" })
  ).status(),
  422,
);
assert.equal(
  (await props("/?view=requests&state=Emergency")).alerts.emergency,
  urgent.alerts.emergency - 1,
);
const id = r.tables.orders[0].id;
assert.equal((await post("/correct/1/orders/" + id, {})).status(), 422);
assert.equal(
  (
    await post("/correct/1/orders/" + id, { reason: "Duplicate in test data" })
  ).status(),
  302,
);
assert.equal(
  (await post("/action/1/orders/" + id + "/Start", {})).status(),
  422,
);
console.log("Emergency, rejection and cancellation checks passed");
await c.dispose();
