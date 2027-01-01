import { spawn } from "node:child_process";
import { chooseRequired } from "./choices";
import { test, expect } from "@playwright/test";
test.use({
  launchOptions: {
    executablePath: process.env.CHROMIUM || "/usr/bin/chromium",
  },
  baseURL: process.env.BASE_URL || "http://127.0.0.1:8080",
});
test.setTimeout(90000);
async function login(page) {
  await page.goto("/login");
  await page.locator("[type=email]").fill("admin@example.test");
  await page.locator("[type=password]").fill(process.env.TEST_PASSWORD);
  await page.getByRole("button", { name: "Sign in →" }).click();
  await expect(page.locator("nav")).toBeAttached();
}
// WCAG contrast of an element's text against its nearest solid background.
const contrast = (el) => {
  const rgb = (c) => c.match(/[\d.]+/g).map(Number);
  const light = (c) =>
    rgb(c)
      .slice(0, 3)
      .map((v) => v / 255)
      .map((v) => (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4))
      .reduce((s, v, i) => s + v * [0.2126, 0.7152, 0.0722][i], 0);
  let back = el;
  while (back && (rgb(getComputedStyle(back).backgroundColor)[3] ?? 1) === 0)
    back = back.parentElement;
  const a = light(getComputedStyle(el).color),
    b = light(getComputedStyle(back || document.body).backgroundColor);
  return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
};
test("dialogs hold focus and array filters are refused", async ({ page }) => {
  await login(page);
  await page.getByRole("button", { name: "Report fault" }).click();
  const dialog = page.getByRole("dialog");
  await expect(dialog).toBeFocused();
  for (const key of ["Tab", "Shift+Tab"])
    for (let i = 0; i < 25; i++) {
      await page.keyboard.press(key);
      expect(
        await dialog.evaluate((d) => d.contains(document.activeElement)),
      ).toBe(true);
    }
  await page.getByRole("button", { name: "Cancel", exact: true }).click();
  await expect(
    page.getByRole("button", { name: "Report fault" }),
  ).toBeFocused();
  expect((await page.request.get("/?view=assets&state[]=x")).status()).toBe(
    400,
  );
  await expect(page.getByText("AGPL-3.0 source")).toHaveAttribute(
    "href",
    /^https:/,
  );
});
for (const dark of ["0", "1"])
  test("alerts are readable, theme " + dark, async ({ page }) => {
    await login(page);
    await page.evaluate((v) => (localStorage.dark = v), dark);
    await page.goto("/?view=orders");
    const alerts = page.locator(".alerts button");
    await expect(alerts.first()).toBeVisible();
    for (const alert of await alerts.all())
      expect(await alert.evaluate(contrast)).toBeGreaterThanOrEqual(4.5);
  });
test("phone shows every alert and job tab", async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 840 });
  await login(page);
  const inside = async (items) => {
    await expect(items.first()).toBeVisible();
    for (const item of await items.all()) {
      const box = await item.boundingBox();
      expect(box.x).toBeGreaterThanOrEqual(0);
      expect(box.x + box.width).toBeLessThanOrEqual(390);
    }
  };
  await page.goto("/?view=orders&state=Active");
  await inside(page.locator(".alerts button"));
  await page.locator("tbody tr").first().click();
  await inside(page.locator(".execution .tabs button"));
});
test("MFA notice stays on the dashboard and can be dismissed", async ({
  page,
}) => {
  await login(page);
  const notice = page.locator(".notice");
  await expect(notice).toBeVisible();
  await page.goto("/?view=orders");
  await expect(page.locator("h1")).toHaveText("Work orders");
  await expect(notice).toHaveCount(0);
  await page.goto("/");
  await page.getByRole("button", { name: "Dismiss for 30 days" }).click();
  await page.reload();
  await expect(page.locator("h1")).toHaveText("Dashboard");
  await expect(notice).toHaveCount(0);
});
test("exported assets can be imported again", async ({ page }) => {
  await login(page);
  const before = await page.request.get("/download/1/assets");
  const name = "Round trip " + Date.now();
  const [heading] = (await before.text()).split("\n");
  const count = heading.split(",").length;
  await page.goto("/?view=assets");
  await page.getByRole("button", { name: "Import", exact: true }).click();
  await page.locator("input[type=file]").setInputFiles({
    name: "assets.csv",
    mimeType: "text/csv",
    buffer: Buffer.from(
      heading + "\nR-1," + name + ",".repeat(count - 2) + "\n",
    ),
  });
  await page.getByRole("button", { name: "Import 1 assets" }).click();
  await expect(page.getByText(name, { exact: true })).toBeVisible();
});
test("repeated asset import asks before adding copies", async ({ page }) => {
  await login(page);
  const name = "Repeat " + Date.now();
  const choose = async (body) => {
    await page.goto("/?view=assets");
    await page.getByRole("button", { name: "Import", exact: true }).click();
    await page.locator("input[type=file]").setInputFiles({
      name: "assets.csv",
      mimeType: "text/csv",
      buffer: Buffer.from(body, "latin1"),
    });
  };
  const file =
    "name,category,commissioned,purchase_cost\n" +
    name +
    ',Caf\u00e9,01/02/2024,"1,250.00"\n';
  await choose(file);
  const preview = page.locator(".preview");
  await expect(preview).toContainText("Caf\u00e9");
  await expect(preview).toContainText("2024-02-01");
  await expect(preview).toContainText("1250.00");
  await page.getByLabel(/Dates such as/).selectOption("mdy");
  await expect(preview).toContainText("2024-01-02");
  await page.getByRole("button", { name: "Import 1 assets" }).click();
  await expect(page.getByText(name, { exact: true })).toHaveCount(1);
  await choose(file + name + " B,,,\n");
  await page.getByRole("button", { name: "Import 2 assets" }).click();
  await expect(page.locator(".import [role=alert]")).toContainText(
    "Nothing has been imported yet",
  );
  await page.getByRole("button", { name: "Skip assets already here" }).click();
  await expect(page.getByText(name + " B", { exact: true })).toBeVisible();
  await expect(page.getByText(name, { exact: true })).toHaveCount(1);
});
test("phone registers need no sideways scrolling", async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 840 });
  await login(page);
  for (const view of ["orders", "assets", "parts", "plans"]) {
    await page.goto("/?view=" + view);
    await expect(page.locator(".stack tbody tr").first()).toBeVisible();
    const wide = await page.evaluate(() =>
      [...document.querySelectorAll(".scroll")].some(
        (x) => x.scrollWidth > x.clientWidth + 1,
      ),
    );
    expect(wide, view).toBe(false);
  }
  await page.goto("/?view=orders");
  await expect(
    page.locator(".stack tbody tr").first().locator("[data-label='Status']"),
  ).toBeVisible();
  await page.getByLabel("Sort by").selectOption("due asc");
  await expect(page).toHaveURL(/dir=asc.*sort=due/);
  await page.goto("/?view=assets");
  await page.locator(".stack tbody tr").first().click();
  await page.getByLabel("Section").selectOption("Warranty");
  await expect(page.getByRole("dialog")).toContainText(/warranty/i);
});
test("a fault photo waits in the browser while others are processed", async ({
  page,
}) => {
  await login(page);
  const name = "Busy photo " + Date.now();
  // Hold both conversions and the single waiting place on the server.
  const holder = spawn("php", [
    "-r",
    'foreach(["photo","photo-1","photo-wait"] as $n){$f[]=$h=fopen("storage/framework/$n.lock","c");flock($h,LOCK_EX);}echo "x";sleep(60);',
  ]);
  await new Promise((ready) => holder.stdout.once("data", ready));
  try {
    await page.goto("/?view=requests");
    await page.getByRole("button", { name: "Report fault" }).first().click();
    const dialog = page.getByRole("dialog");
    await dialog.locator("input").first().fill(name);
    await dialog.locator("input[type=file]").setInputFiles({
      name: "fault.png",
      mimeType: "image/png",
      buffer: Buffer.from(
        "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=",
        "base64",
      ),
    });
    await chooseRequired(dialog);
    await dialog.getByRole("button", { name: "Save" }).click();
    const toast = page.locator(".toast");
    await expect(toast).toContainText("Adding its photo");
    await page.waitForTimeout(3000);
    await expect(toast).toContainText("Adding its photo");
    holder.kill();
    await expect(toast).toContainText("Photo added to");
    await page.getByText(name, { exact: true }).first().click();
    await expect(page.getByAltText("Fault photograph")).toBeVisible();
  } finally {
    holder.kill();
  }
});
test("record links with impossible numbers are not found", async ({ page }) => {
  await login(page);
  const reply = await page.request.get("/order-file/99999999999999999999");
  expect(reply.status()).toBe(404);
});
