import { choose } from "./choices";
import { test, expect } from "@playwright/test";
test.use({
  launchOptions: {
    executablePath: process.env.CHROMIUM || "/usr/bin/chromium",
  },
  baseURL: process.env.BASE_URL || "http://127.0.0.1:8080",
  viewport: { width: 1440, height: 970 },
});
test.setTimeout(150000);
test("asset register and lifecycle", async ({ page }) => {
  page.on("pageerror", (err) => console.log(err.message));
  const button = (name, scope = page) =>
    scope.getByRole("button", { name, exact: true }).first();
  const click = async (name, scope) =>
    button(name, scope).click({ timeout: 7000 });
  const dialog = page.getByRole("dialog"),
    key = "Pump " + Date.now();
  const open = () =>
    page.getByText(key, { exact: true }).first().click({ timeout: 6000 });
  const saved = () => expect(dialog).toHaveCount(0);
  await page.goto("/");
  await page.locator("[type=email]").fill("admin@example.test");
  await page.locator("[type=password]").fill(process.env.TEST_PASSWORD);
  await click("Sign in →");
  await click("Assets");
  await click("Import");
  const file = page.locator("input[type=file]");
  if (process.env.TEST_XLSX) {
    await file.setInputFiles(process.env.TEST_XLSX);
    await expect(page.locator(".preview")).toContainText("Process pump");
  }
  await file.setInputFiles({
    name: "assets.csv",
    mimeType: "text/csv",
    buffer: Buffer.from(
      "name,category,manufacturer,model,serial\n" +
        key +
        ",Utilities,Westfield,AX-100," +
        Date.now(),
    ),
  });
  await click("Import 1 assets");
  await expect(page.locator(".preview")).toHaveCount(0);
  await page.getByLabel("Select " + key, { exact: true }).check();
  await page.getByLabel("Change field").selectOption("condition");
  await page.getByLabel("New value").selectOption("Excellent");
  await click("Apply changes");
  await expect(page.locator("tbody tr").first()).toContainText("Excellent");
  await open();
  await click("Edit", dialog);
  await click("Add field");
  await page.getByLabel("Field name").fill("Motor power");
  await page.getByLabel("Field value").fill("30 kW");
  await click("Save");
  await saved();
  await open();
  await click("Specifications");
  await expect(dialog).toContainText("30 kW");
  await click("Parts");
  await choose(dialog.locator("form select"), { index: 1 });
  await click("Save part");
  await expect(dialog).toContainText("1 required");
  await click("Warranty");
  await dialog.locator("input").fill("Replacement seal");
  await click("Record claim");
  await click("Accepted");
  await expect(button("Accepted")).toHaveCount(0);
  await expect(dialog.locator(".entry")).toContainText("Accepted");
  await click("Photographs");
  await dialog.locator("input[type=file]").setInputFiles({
    name: "test.png",
    mimeType: "image/png",
    buffer: Buffer.from(
      "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=",
      "base64",
    ),
  });
  await dialog.getByLabel("Caption").fill("Test photo");
  await click("Upload photograph");
  await expect(dialog.locator(".gallery img")).toHaveCount(1);
  await expect
    .poll(() => dialog.locator(".gallery img").evaluate((i) => i.naturalWidth))
    .toBe(1);
  await click("Duplicate");
  await dialog
    .locator("input")
    .first()
    .fill(key + " copy");
  await click("Save");
  await saved();
  await click("Hierarchy");
  await expect(page.locator("tbody")).toContainText(key + " copy");
  await click("List");
  await open();
  if (await button("Transfer").isVisible()) {
    await click("Transfer");
    await choose(dialog.locator("form select"), { index: 1 });
    await dialog.getByLabel("Reason for transfer").fill("Test move");
    await click("Confirm transfer");
    await saved();
    await expect(page.getByText(key, { exact: true })).toHaveCount(0);
    await page.getByLabel("Site", { exact: true }).selectOption({ index: 1 });
    await expect(page.locator("h1")).toHaveText("Dashboard");
    await click("Assets");
    await open();
    await click("Activity");
    await expect(dialog).toContainText("Test move");
  }
});
