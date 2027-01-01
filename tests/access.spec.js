import { createHash } from "node:crypto";
import { readFileSync } from "node:fs";
const build = createHash("sha256")
  .update(readFileSync("public/build/manifest.json"))
  .digest("hex")
  .slice(0, 16);
import { test, expect } from "@playwright/test";
test.use({ baseURL: process.env.ACCESS_URL });
test("access boundaries, password change, individual revocation and role change", async ({
  playwright,
  baseURL,
}) => {
  test.skip(
    !process.env.ACCESS_URL,
    "Use a separate demo server for account lifecycle tests",
  );
  test.setTimeout(120000);
  const pass = process.env.TEST_PASSWORD;
  const email = "admin@example.test";
  const clients = [];
  async function send(c, path, data) {
    const cookies = (await c.storageState()).cookies;
    const token = decodeURIComponent(
      cookies.find((x) => x.name === "XSRF-TOKEN").value,
    );
    return c.post(path, {
      data,
      headers: { Accept: "application/json", "X-XSRF-TOKEN": token },
      maxRedirects: 0,
    });
  }
  async function login(name, password) {
    const c = await playwright.request.newContext({ baseURL });
    clients.push(c);
    await c.get("/login");
    const res = await send(c, "/login", { email: name, password });
    expect(res.status()).toBe(302);
    return c;
  }
  async function profile(c) {
    const res = await c.get("/account", {
      headers: {
        "X-Inertia": "true",
        "X-Inertia-Version": build,
        Accept: "application/json",
      },
    });
    expect(res.status()).toBe(200);
    return (await res.json()).props;
  }
  try {
    const admin = await login(email, pass);
    const config = await profile(admin);
    const site = config.sites[0].id;
    const name = "employee" + Date.now() + "@example.test";
    expect(
      (
        await send(admin, "/save/" + site + "/users", {
          name: "Test Operator",
          email: name,
          password: pass,
          role: "Requester",
        })
      ).status(),
    ).toBe(302);
    const employee = await login(name, pass);
    const own = await profile(employee);
    expect(own.restricted).toBe(true);
    expect(
      (await employee.get("/", { maxRedirects: 0 })).headers().location,
    ).toContain("/account");
    expect(own.people.length).toBe(1);
    expect(own.sites).toHaveLength(0);
    expect(own.checks).toHaveLength(0);
    const rights = {
      person: own.me.id,
      version: own.people[0].edit_version,
      role: "Engineer",
      sites: [site],
      current_password: pass,
    };
    expect((await send(employee, "/account/access", rights)).status()).toBe(
      403,
    );
    expect(
      (
        await send(admin, "/account/access", {
          ...rights,
          person: config.me.id,
        })
      ).status(),
    ).toBe(422);
    expect((await send(admin, "/account/access", rights)).status()).toBe(200);
    expect((await employee.get("/account", { maxRedirects: 0 })).status()).toBe(
      302,
    );
    const fresh = await login(name, pass);
    expect((await profile(fresh)).me.role).toBe("Engineer");
    const session = (await profile(admin)).sessions.find(
      (s) => s.user_id === own.me.id,
    );
    expect(
      (
        await send(admin, "/account/revoke", {
          ref: session.ref,
          current_password: pass,
        })
      ).status(),
    ).toBe(200);
    expect((await fresh.get("/account", { maxRedirects: 0 })).status()).toBe(
      302,
    );
    const newPass = "change-" + Date.now();
    const current = await login(name, pass);
    expect(
      (
        await send(current, "/account/password", {
          current_password: pass,
          password: newPass,
          password_confirmation: newPass,
        })
      ).status(),
    ).toBe(200);
    expect((await profile(await login(name, newPass))).me.role).toBe(
      "Engineer",
    );
    const updated = await login(name, newPass);
    const reset = await send(updated, "/account/recovery", {
      current_password: newPass,
    });
    expect(reset.status()).toBe(200);
    const [reset_code] = (await reset.json()).codes;
    const guest = await playwright.request.newContext({ baseURL });
    clients.push(guest);
    await guest.get("/login");
    const password = "Recover-" + Date.now();
    const data = {
      email: name,
      reset_code,
      password,
      password_confirmation: password,
    };
    expect((await send(guest, "/reset", data)).status()).toBe(302);
    expect((await updated.get("/account", { maxRedirects: 0 })).status()).toBe(
      302,
    );
    expect(
      (
        await send(guest, "/reset", {
          ...data,
          password: pass,
          password_confirmation: pass,
        })
      ).status(),
    ).toBe(422);
    expect((await profile(await login(name, password))).restricted).toBe(false);
  } finally {
    for (const c of clients) await c.dispose();
  }
});
