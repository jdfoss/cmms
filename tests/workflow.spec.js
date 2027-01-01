import { chooseRequired } from "./choices";
import { test, expect } from "@playwright/test";
test.use({
  launchOptions: {
    executablePath: process.env.CHROMIUM || "/usr/bin/chromium",
  },
  baseURL: process.env.BASE_URL || "http://127.0.0.1:8080",
});
test.setTimeout(120000);
test("fault to close, asset, parts and mobile", async ({
  page,
  playwright,
  baseURL,
}) => {
  page.on("pageerror", (e) => console.log(e.message));
  page.on("response", (r) => {
    if (r.status() >= 400) console.log(r.status(), r.url());
  });
  const click = async (name) =>
    page
      .getByRole("button", { name, exact: true })
      .first()
      .click({ timeout: 4000 });
  const modal = page.getByRole("dialog");
  const key = "Test " + Date.now();
  await page.goto("/");
  await page.locator("[type=email]").fill("admin@example.test");
  await page.locator("[type=password]").fill(process.env.TEST_PASSWORD);
  await click("Sign in →");
  await expect(page.locator("h1")).toHaveText("Dashboard");
  await page.waitForTimeout(800);
  await page.screenshot({ path: "/tmp/home.png" });
  await click("Report fault");
  await modal.locator("input").first().fill(key);
  await chooseRequired(modal);
  await click("Save");
  await expect(modal).toHaveCount(0);
  await click("Service requests");
  const open = () =>
    page.getByText(key, { exact: true }).first().click({ timeout: 3000 });
  await open();
  await click("Create work order");
  await expect(modal).toHaveCount(0);
  await page.locator("nav button").filter({ hasText: "Work orders" }).click();
  for (const act of ["Start", "Pause", "Resume", "Complete", "Close"]) {
    if (!["Pause", "Complete"].includes(act)) await open();
    if (act === "Close") {
      const id = new URL(
        await modal
          .getByText("Job link", { exact: true })
          .evaluate((a) => a.href),
      ).searchParams.get("job");
      const site = new URL(page.url()).searchParams.get("site");
      const send = async (ctx, path, data) => {
        const token = decodeURIComponent(
          (await ctx.storageState()).cookies.find(
            (c) => c.name === "XSRF-TOKEN",
          ).value,
        );
        return ctx.post(path, {
          data,
          maxRedirects: 0,
          headers: { Accept: "application/json", "X-XSRF-TOKEN": token },
        });
      };
      const path = "/action/" + site + "/orders/" + id + "/Close";
      const email = "approver" + Date.now() + "@example.test",
        password = process.env.TEST_PASSWORD;
      expect(
        (
          await send(page.request, "/save/" + site + "/users", {
            name: "Independent approver",
            role: "Manager",
            email,
            password,
          })
        ).status(),
      ).toBe(302);
      const org = await (
        await page.request.get("/account", {
          headers: {
            "X-Inertia": "true",
            "X-Inertia-Version": await page.request
              .get("/alerts/" + site)
              .then(async (r) => (await r.json()).version),
          },
        })
      ).json();
      const signoff = async (on, version) =>
        (
          await send(page.request, "/account/organisation", {
            current_password: process.env.TEST_PASSWORD,
            name: org.props.org.name,
            timezone: org.props.org.timezone,
            second_signoff: on,
            version,
          })
        ).status();
      const version = org.props.org.edit_version;
      expect(await signoff(true, version)).toBe(200);
      expect((await send(page.request, path, {})).status()).toBe(422);
      const alerts = await page.request.get("/alerts/" + site);
      expect((await alerts.json()).closure).toBeGreaterThan(0);
      const approver = await playwright.request.newContext({ baseURL });
      await approver.get("/login");
      expect(
        (await send(approver, "/login", { email, password })).status(),
      ).toBe(302);
      const fresh = "Change-" + Date.now();
      expect(
        (
          await send(approver, "/account/password", {
            current_password: password,
            password: fresh,
            password_confirmation: fresh,
          })
        ).status(),
      ).toBe(200);
      expect((await send(approver, path, {})).status()).toBe(302);
      expect(await signoff(false, version + 1)).toBe(200);
      await approver.dispose();
      await click("Dismiss");
      continue;
    }
    await click(act);
    if (act === "Complete") {
      await modal.locator("input").first().fill("2");
      await modal.locator("textarea").fill("Fixed");
      await chooseRequired(modal);
      await click("Save");
    }
    if (["Start", "Resume"].includes(act))
      await expect(modal.locator(".pill").first()).toHaveText("In progress");
    else await expect(modal).toHaveCount(0);
  }
  await click("Assets");
  await click("New asset");
  await modal.locator("input").first().fill(key);
  await chooseRequired(modal);
  await click("Save");
  await expect(modal).toHaveCount(0);
  await open();
  await expect(modal.locator("img")).toHaveAttribute("src", /^data:/);
  await click("Dismiss");
  await click("Stock movements");
  await click("New stock movement");
  await modal.locator("input[type=text]").fill("-999999");
  await modal.locator("textarea").fill("Issue");
  await chooseRequired(modal);
  await click("Save");
  await expect(modal).toContainText("Insufficient stock");
  await modal.locator("input[type=text]").fill("2");
  await chooseRequired(modal);
  await click("Save");
  await expect(modal).toHaveCount(0);
  await click("Dashboard");
  await page.setViewportSize({ width: 390, height: 840 });
  await page.screenshot({ path: "/tmp/mobile.png" });
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(
    390,
  );
});
test("new order, weekly planner, receipt and fault-only account", async ({
  page,
}) => {
  const key = "Store " + Date.now();
  const click = (name) =>
    page
      .getByRole("button", { name, exact: true })
      .first()
      .click({ timeout: 6000 });
  const dialog = page.getByRole("dialog");
  const save = async () => {
    await chooseRequired(dialog);
    await click("Save");
    await expect(dialog).toHaveCount(0);
  };
  const first = () => dialog.locator("input").first();
  const login = async (email) => {
    await page.goto("/login");
    await page.locator("[type=email]").fill(email);
    await page.locator("[type=password]").fill(process.env.TEST_PASSWORD);
    await click("Sign in →");
  };
  await login("admin@example.test");
  await click("New work order");
  await first().fill(key);
  await save();
  await click("Planner");
  await page.getByLabel("Search all jobs").fill(key);
  await expect(page.locator(".lanes")).toContainText(key);
  await click("Inventory");
  await click("New part");
  for (const [i, x] of [key, key, "A-2", "2", "4.52"].entries())
    await dialog.locator("input").nth(i).fill(x);
  await save();
  await click("Suppliers");
  await click("New supplier");
  await first().fill(key);
  await save();
  await click("Purchase orders");
  await click("New purchase order");
  await first().fill(key);
  await dialog.getByRole("textbox", { name: "Units *", exact: true }).fill("8");
  await save();
  await page.locator("tbody tr").first().click();
  await click("Receive stock");
  await expect(dialog).toHaveCount(0);
  await click("Inventory");
  await expect(
    page.locator("tbody tr").first().locator("td").nth(3),
  ).toHaveText("8");
  await click("Documents");
  await click("New document");
  await first().fill(key);
  await dialog.locator("input[type=file]").setInputFiles({
    name: "test.txt",
    mimeType: "text/plain",
    buffer: Buffer.from("Check filter every eight weeks."),
  });
  await save();
  await click("Users");
  await click("New user");
  const email = "request" + Date.now() + "@example.test";
  for (const [i, x] of [key, email, process.env.TEST_PASSWORD].entries())
    await dialog.locator("input").nth(i).fill(x);
  await dialog.locator("select").selectOption("Requester");
  await save();
  await page.getByTitle("Sign out").click();
  await expect(page.locator("h1")).toHaveText("Sign in");
  await login(email);
  const fresh = "Engineer-" + Date.now();
  await page.getByLabel("Current password").fill(process.env.TEST_PASSWORD);
  await page.getByLabel("New password", { exact: true }).fill(fresh);
  await page.getByLabel("Confirm new password").fill(fresh);
  await page.getByRole("button", { name: "Change password" }).click();
  await expect(
    page.getByText("Change your temporary password", { exact: false }),
  ).toHaveCount(0);
  await page.getByText("Workspace", { exact: true }).click();
  await expect(page.locator("h1")).toHaveText("Service requests");
  await expect(page.locator("nav")).not.toContainText("Work orders");
  const res = await page.request.get("/?site=999999");
  expect(res.status()).toBe(403);
});
