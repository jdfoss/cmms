import { choose } from "./choices";
import { chooseRequired } from "./choices";
import { test, expect } from "@playwright/test";
test.use({
  launchOptions: {
    executablePath: process.env.CHROMIUM || "/usr/bin/chromium",
  },
  baseURL: process.env.BASE_URL || "http://127.0.0.1:8080",
});
test.setTimeout(120000);
test("work execution with enforced checks and labour", async ({ page }) => {
  page.on("pageerror", (e) => console.log(e.message));
  const job = "Check pump " + Date.now();
  const dialog = page.getByRole("dialog");
  const click = (name) =>
    page
      .getByRole("button", { name, exact: true })
      .first()
      .click({ timeout: 7000 });
  const open = () =>
    page.getByText(job, { exact: true }).first().click({ timeout: 6000 });
  await page.goto("/");
  await page.locator("[type=email]").fill("admin@example.test");
  await page.locator("[type=password]").fill(process.env.TEST_PASSWORD);
  await click("Sign in →");
  await click("New work order");
  await dialog.locator("input").first().fill(job);
  await chooseRequired(dialog);
  await click("Save");
  await expect(dialog).toHaveCount(0);
  await page.locator("nav button").filter({ hasText: "Work orders" }).click();
  await open();
  await click("Checklist");
  await dialog.getByPlaceholder("Required task").fill("Inspect seals");
  await click("Add task");
  await expect(dialog).toContainText("Inspect seals");
  await click("Team");
  await choose(dialog.locator("select"), { index: 1 });
  await click("Assign");
  await expect(dialog).toContainText("Remove");
  // Starting keeps the job open so the timer is one tap away.
  await click("Start");
  await expect(dialog.locator(".pill").first()).toHaveText("In progress");
  await click("Labour");
  await click("Start timer");
  await expect(dialog).toContainText("Running");
  await click("Pause");
  await expect(dialog).toContainText("Stop running labour timers");
  await click("Stop timer");
  await expect(dialog).toContainText("1 min");
  await dialog.getByPlaceholder("Minutes").fill("29");
  await click("Log time");
  await expect(dialog).toContainText("30 minutes");
  await click("Complete");
  await expect(dialog.locator("input").first()).toHaveValue("0.50");
  await dialog.locator("textarea").fill("Checked");
  await chooseRequired(dialog);
  await click("Save");
  await expect(dialog).toContainText("Complete every checklist item");
  await click("Cancel");
  await open();
  await click("Checklist");
  await click("Mark done");
  await expect(dialog).toContainText("Undo");
  await click("Notes");
  await dialog.getByPlaceholder("Work update").fill("Seals inspected");
  await click("Add note");
  await expect(dialog.locator(".entry")).toContainText("Seals inspected");
  await click("Files");
  await dialog.getByLabel("Job file").setInputFiles({
    name: "result.txt",
    mimeType: "text/plain",
    buffer: Buffer.from("Inspection result"),
  });
  await dialog.getByPlaceholder("File description").fill("Test report");
  await click("Upload file");
  await expect(dialog.locator(".entry")).toContainText("Test report");
  const file = await page.request.get(
    await dialog.locator("a.entry").getAttribute("href"),
  );
  expect(await file.text()).toBe("Inspection result");
  await click("Materials");
  const stocked = dialog
    .locator("select option")
    .filter({ hasText: /·\s*[1-9]\d* available/ })
    .first();
  await expect(stocked).toBeAttached();
  await choose(dialog.locator("select"), await stocked.getAttribute("value"));
  await click("Issue stock");
  await expect(dialog).toContainText("Issued");
  await click("Complete");
  await dialog.locator("textarea").fill("Checked and tested");
  await chooseRequired(dialog);
  await click("Save");
  await expect(dialog).toHaveCount(0);
  await open();
  await expect(dialog).toContainText("Checked and tested");
  await click("+ Follow-up work order");
  await chooseRequired(dialog);
  await click("Save");
  await expect(dialog).toHaveCount(0);
  await expect(
    page.getByText("Follow up · " + job, { exact: true }),
  ).toBeVisible();
});
