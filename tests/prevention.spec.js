import { choose } from "./choices";
import { chooseRequired } from "./choices";
import { test, expect } from "@playwright/test";
test.use({
  launchOptions: {
    executablePath: process.env.CHROMIUM || "/usr/bin/chromium",
  },
  baseURL: process.env.BASE_URL || "http://127.0.0.1:8080",
});
test.setTimeout(90000);
test("procedure to planned work and meter trigger", async ({ page }) => {
  const dialog = page.getByRole("dialog"),
    name = "Service " + Date.now();
  const click = (n) =>
    page
      .getByRole("button", { name: n, exact: true })
      .first()
      .click({ timeout: 6000 });
  const save = async () => {
    await chooseRequired(dialog);
    await click("Save");
    await expect(dialog).toHaveCount(0);
  };
  const title = (s) => dialog.locator("input").first().fill(s);
  await page.goto("/");
  await page.locator("[type=email]").fill("admin@example.test");
  await page.locator("[type=password]").fill(process.env.TEST_PASSWORD);
  await click("Sign in →");
  await click("Procedures");
  await click("New procedure");
  await title(name);
  await dialog.locator("textarea").first().fill("Check seals\nTest pressure");
  await save();
  await click("PPM schedules");
  await click("New maintenance plan");
  await title(name);
  await choose(
    dialog
      .locator("label")
      .filter({ hasText: /^Procedure/ })
      .locator("select"),
    { label: name },
  );
  await save();
  await click("Show 12-month forecast");
  await expect(page.locator(".months strong")).toHaveCount(12);
  await click("Generate due work");
  await expect(
    page.getByRole("status").filter({ hasText: "Generated" }),
  ).toBeVisible();
  await page.locator("nav button").filter({ hasText: "Work orders" }).click();
  await page.getByText(name, { exact: true }).first().click();
  await click("Checklist");
  await expect(dialog).toContainText("Test pressure");
  await click("Dismiss");
  await click("Meter triggers");
  await click("New meter trigger");
  await title("Usage " + name);
  await dialog.getByLabel("Meter name").fill(name);
  await dialog.getByLabel("Unit").fill("h");
  await dialog.getByLabel("Trigger at").fill("500");
  await save();
  await click("Meter readings");
  await click("New meter reading");
  await title(name);
  await dialog.getByLabel("Reading").fill("501");
  await dialog.getByLabel("Unit").fill("h");
  await save();
  await page.locator("nav button").filter({ hasText: "Work orders" }).click();
  await expect(page.getByText("Usage " + name, { exact: true })).toBeVisible();
});
