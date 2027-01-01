import { test, expect } from "@playwright/test";
test.use({
  launchOptions: {
    executablePath: process.env.CHROMIUM || "/usr/bin/chromium",
  },
  baseURL: process.env.BASE_URL,
});
test("URLs, navigation, draft protection, security headers and offline startup", async ({
  page,
  context,
}) => {
  test.setTimeout(90000);
  const login = await page.goto("/login");
  expect(login.headers()["content-security-policy"]).toContain(
    "script-src 'self'",
  );
  expect(login.headers()["x-powered-by"]).toBeUndefined();
  await page.locator("[type=email]").fill("admin@example.test");
  await page.locator("[type=password]").fill(process.env.TEST_PASSWORD);
  await page.getByRole("button", { name: "Sign in →" }).click();
  const nav = (name) =>
    page.locator("nav button").filter({ hasText: name }).first().click();
  await nav("Work orders");
  await expect(page).toHaveURL(/view=orders/);
  await page.reload();
  await expect(page.locator("h1").first()).toHaveText("Work orders");
  await page.locator("tbody tr").first().click();
  await expect(page.getByRole("dialog")).toBeFocused();
  await page.evaluate(() => history.back());
  await expect(page.getByRole("dialog")).toHaveCount(0);
  await expect(page).toHaveURL(/view=orders/);
  await page.locator("tbody tr").first().click();
  await page.keyboard.press("Escape");
  await expect(page.locator("tbody tr").first()).toBeFocused();
  await page.locator("tbody tr").first().click();
  const url = await page
    .getByText("Job link", { exact: true })
    .getAttribute("href");
  await page.goto(url);
  await expect(page.getByRole("dialog")).toBeVisible();
  await page.getByLabel("Dismiss").click();
  await nav("Assets");
  await expect(page.locator("h1").first()).toHaveText("Assets");
  await page.goBack();
  await expect(page.locator("h1").first()).toHaveText("Work orders");
  await page.goto("/");
  await page.getByRole("button", { name: "Report fault" }).click();
  const draft = page.getByRole("dialog").locator("input[type=text]").first();
  await draft.fill("Do not lose");
  page.once("dialog", (dialog) => dialog.dismiss());
  await page.evaluate(() => history.back());
  await expect(page.getByRole("dialog")).toBeVisible();
  await page.mouse.click(1, 1);
  await expect(draft).toHaveValue("Do not lose");
  await page.getByRole("button", { name: "Cancel", exact: true }).click();
  await nav("My work");
  await page.getByText("Save assignments for offline notes").click();
  await expect(page.getByText(/Saved this page of job numbers/)).toBeVisible();
  await context.setOffline(true);
  const cold = await context.newPage();
  await cold.goto("/");
  await expect(cold.locator("h1")).toHaveText("Offline field notes");
  await cold.getByLabel("Field note").fill("Cold start");
  await cold.getByRole("button").click();
  await expect(cold.getByRole("status")).toHaveText("Saved on this device");
  await context.setOffline(false);
});
