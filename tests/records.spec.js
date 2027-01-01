import { createHash } from "node:crypto";
import { readFileSync } from "node:fs";
const build = createHash("sha256")
  .update(readFileSync("public/build/manifest.json"))
  .digest("hex")
  .slice(0, 16);
import { test, expect } from "@playwright/test";
test.use({ baseURL: process.env.BASE_URL });
test("ongoing breakdown, conflicting update, multiple purchase lines and deletion", async ({
  request,
}) => {
  test.setTimeout(90000);
  async function send(url, data, method = "POST", multipart = false) {
    const token = decodeURIComponent(
      (await request.storageState()).cookies.find(
        (x) => x.name === "XSRF-TOKEN",
      ).value,
    );
    return request.fetch(url, {
      method,
      headers: { Accept: "application/json", "X-XSRF-TOKEN": token },
      ...(multipart ? { multipart: data } : { data }),
      maxRedirects: 0,
    });
  }
  async function read(view) {
    const response = await request.get("/?view=" + view, {
      headers: { "X-Inertia": "true", "X-Inertia-Version": build },
    });
    return (await response.json()).props;
  }
  await request.get("/login");
  expect(
    (
      await send("/login", {
        email: "admin@example.test",
        password: process.env.TEST_PASSWORD,
      })
    ).status(),
  ).toBe(302);
  const { site, tables } = await read("downtime"),
    name = "Stop " + Date.now();
  const save = "/save/" + site + "/";
  const stamp = (n) =>
    new Date(Date.now() - n * 60000).toISOString().slice(0, 16);
  const record = {
    asset_id: tables.assets[0].id,
    name,
    started: stamp(120),
    ended: null,
    classification: "Unplanned",
    cause: "Other",
  };
  expect((await send(save + "downtime", record)).status()).toBe(302);
  const row = (await read("downtime")).tables.downtime.find(
    (x) => x.name === name,
  );
  const end = { ...record, edit_version: row.edit_version, ended: stamp(5) };
  const edit = save + "downtime/" + row.id;
  expect((await send(edit, end)).status()).toBe(302);
  expect((await send(edit, end)).status()).toBe(422);
  const parts = tables.parts;
  const supplier_id =
    tables.suppliers[0]?.id ||
    (await (async () => {
      await send(save + "suppliers", { name });
      return (await read("suppliers")).tables.suppliers[0].id;
    })());
  if (parts.length < 2) {
    await send(save + "parts", {
      name,
      sku: "R" + Date.now(),
      price: 5,
      minimum: 2,
    });
    parts.push((await read("parts")).tables.parts[0]);
  }
  expect(
    (
      await send(save + "purchases", {
        name,
        supplier_id,
        due: stamp(0).slice(0, 10),
        part_id: parts[0].id,
        units: 2,
        unit_cost: "2.50",
        lines: [{ part_id: parts[1].id, units: 3, unit_cost: "5.50" }],
      })
    ).status(),
  ).toBe(302);
  const lines = (await read("purchases")).tables.purchases.filter(
    (x) => x.name === name,
  );
  expect(lines.length).toBe(2);
  expect(lines[0].group_id).toBe(lines[1].group_id);
  expect(
    (
      await send(
        save + "documents",
        {
          name,
          file: {
            name: "pump-manual.txt",
            mimeType: "text/plain",
            buffer: Buffer.from("Maintenance notes"),
          },
        },
        "POST",
        true,
      )
    ).status(),
  ).toBe(302);
  const doc = (await read("documents")).tables.documents.find(
    (x) => x.name === name,
  );
  const url = "/document/" + doc.id;
  expect((await request.get(url)).headers()["content-disposition"]).toContain(
    "pump-manual.txt",
  );
  expect(
    (await send("/upload/documents/" + doc.id, {}, "DELETE")).status(),
  ).toBe(302);
  expect((await request.get(url)).status()).toBe(403);
  expect(
    (await read("documents")).tables.documents.some((x) => x.id === doc.id),
  ).toBe(false);
});
