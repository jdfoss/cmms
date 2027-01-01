import { choose } from "./choices";
import { chooseRequired } from "./choices";
import { test, expect } from "@playwright/test";
test.use({
  launchOptions: {
    executablePath: process.env.CHROMIUM || "/usr/bin/chromium",
  },
  baseURL: process.env.BASE_URL || "http://127.0.0.1:8080",
  viewport: { width: 1480, height: 1040 },
});
test.setTimeout(120000);
test("drag and reschedule, protect due date and block conflicting leave", async ({
  page,
}) => {
  page.on("pageerror", (err) => console.log(err.message));
  const click = (name) =>
    page
      .getByRole("button", { name, exact: true })
      .first()
      .click({ timeout: 8000 });
  const dialog = page.getByRole("dialog");
  await page.goto("/");
  await page.locator("[type=email]").fill("admin@example.test");
  await page.locator("[type=password]").fill(process.env.TEST_PASSWORD);
  await click("Sign in →");
  await click("Planner");
  const currentWeek = new URL(page.url()).searchParams.get("week");
  await click("Next week");
  await page.waitForURL(
    (url) =>
      url.searchParams.has("week") &&
      url.searchParams.get("week") !== currentWeek,
  );
  await page.evaluate(() => document.fonts.ready.then(() => true));
  const job = page.locator(".pending").first();
  const id = await job.getAttribute("data-order");
  const name = await job
    .locator("span")
    .first()
    .evaluate((n) => n.firstChild.textContent.trim());
  const slot = page.locator("[data-slot]").first();
  const day = (await slot.getAttribute("data-slot"))
    .split("-")
    .slice(1)
    .join("-");
  // Keep both endpoints visible so auto-scroll does not cancel native drag.
  await job.evaluate((el) =>
    el.scrollIntoView({ block: "end", behavior: "instant" }),
  );
  await job.dragTo(slot);
  await expect(dialog).toContainText(name);
  await expect(dialog.getByLabel("Scheduled date")).toHaveValue(day);
  const due = await dialog.locator("p").first().innerText();
  await click("Save booking");
  await expect(dialog).toHaveCount(0);
  await expect(slot).toContainText(name);
  await click("Availability");
  await dialog.getByLabel("Change").selectOption("exception");
  await dialog.getByLabel("From").fill(day);
  await dialog.getByLabel("Through").fill(day);
  await click("Save availability");
  await expect(dialog).toContainText("outside");
  await click("Dismiss");
  await slot.locator("button").first().click();
  await expect(dialog.locator("p").first()).toHaveText(due);
  await click("Unschedule");
  await expect(page.locator('[data-order="' + id + '"]')).toHaveCount(1);
  await click("Availability");
  await dialog.getByLabel("Change").selectOption("exception");
  await dialog.getByLabel("From").fill(day);
  await dialog.getByLabel("Through").fill(day);
  await click("Save availability");
  await expect(slot).toContainText("Leave");
  await click("Availability");
  await dialog.getByLabel("Change").selectOption("reset");
  await dialog.getByLabel("From").fill(day);
  await dialog.getByLabel("Through").fill(day);
  await click("Save availability");
  await expect(slot).toContainText("free");
  await click("Downtime");
  await click("New downtime event");
  await chooseRequired(dialog);
  const asset = await dialog.locator("select").first().inputValue();
  await dialog.locator("input").first().fill("Conveyor fault");
  await dialog
    .locator("[type=datetime-local]")
    .first()
    .fill("2026-06-05T10:00");
  await dialog.locator("[type=datetime-local]").last().fill("2026-06-05T11:30");
  await chooseRequired(dialog);
  await click("Save");
  await expect(dialog).toHaveCount(0);
  await choose(page.locator(".loss select").first(), asset);
  await page.locator(".loss input").first().fill("2026-06-05");
  await page.locator(".loss input[type=date]").last().fill("2026-06-05");
  await expect(page.locator(".totals")).toContainText("1.50");
});
