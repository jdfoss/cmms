import { test, expect } from "@playwright/test";
import { execFileSync } from "node:child_process";
test.use({
  launchOptions: {
    executablePath: process.env.CHROMIUM || "/usr/bin/chromium",
  },
  baseURL: process.env.WIZARD_URL,
});
test.setTimeout(180000);
test("one-time install, MFA, session invalidation and recovery", async ({
  page,
  browser,
}) => {
  test.skip(
    !process.env.WIZARD_URL,
    "Use a dedicated empty migrated installation",
  );
  const pass = process.env.TEST_PASSWORD;
  const email = "first@example.test";
  const click = (name) =>
    page.getByRole("button", { name, exact: true }).click({ timeout: 13000 });
  const field = (name) => page.getByLabel(name, { exact: true });
  const login = async (tab) => {
    await tab.goto(process.env.WIZARD_URL + "/login");
    await tab.getByLabel("Email address").fill(email);
    await tab.getByLabel("Password", { exact: true }).fill(pass);
    await tab.getByRole("button", { name: "Sign in →" }).click();
  };
  const errors = [];
  page.on("pageerror", (err) => errors.push(err.message));
  await page.goto("/install");
  await field("Setup code").fill("invalid");
  await click("Unlock");
  await expect(page.getByRole("alert")).toContainText("Invalid");
  await field("Setup code").fill(process.env.SETUP_CODE);
  await click("Unlock");
  await expect(page.locator("h1")).toHaveText("System checks");
  const replay = await browser.newPage();
  await replay.goto(process.env.WIZARD_URL + "/install");
  await replay.getByLabel("Setup code").fill(process.env.SETUP_CODE);
  await replay.getByRole("button", { name: "Unlock" }).click();
  await expect(replay.getByRole("alert")).toContainText("Invalid");
  await replay.close();
  await click("Continue");
  await field("Organisation name").fill("Westfield Engineering");
  await field("First site").fill("Bristol Works");
  await click("Continue");
  await field("Full name").fill("Site Admin");
  await field("Email address").fill(email);
  await page.locator("[type=password]").first().fill(pass);
  await field("Confirm password").fill(pass);
  await click("Complete installation");
  await expect(page.locator("h1")).toHaveText("Sign in");
  expect((await page.request.get("/install")).status()).toBe(404);
  const second = await browser.newPage();
  await login(second);
  await expect(second.locator("h2")).toHaveText("Security");
  await login(page);

  await expect(page.locator("h2")).toHaveText("Security");
  await field("Current password").fill(pass);
  await click("Set up authenticator");
  const key = await page.locator(".pair code").textContent({ timeout: 15000 });
  const otp = execFileSync(
    "php",
    [
      "-r",
      'require "vendor/autoload.php"; echo (new PragmaRX\\Google2FA\\Google2FA)->getCurrentOtp(trim(stream_get_contents(STDIN)));',
    ],
    { input: key, encoding: "utf8" },
  );
  await field("Verification code").fill(otp);
  await click("Confirm and enable");
  await expect(page.locator(".codes code")).toHaveCount(8);
  const [first, next] = await page.locator(".codes code").allTextContents();
  await click("I saved my codes");
  await second.goto(process.env.WIZARD_URL + "/account");
  await expect(second.locator("h1")).toHaveText("Sign in");
  await second.close();
  await click("System health");
  await expect(page.locator(".checks")).toContainText("PostgreSQL");
  if (process.env.SNAPSHOT)
    await page.screenshot({ path: process.env.SNAPSHOT, fullPage: true });
  await page.getByText("Workspace", { exact: true }).click();
  await page.getByTitle("Sign out").click();
  await expect(page.locator("h1")).toHaveText("Sign in");
  await login(page);
  await field("Verification code").fill(first);
  await click("Verify");
  await expect(page.locator("nav")).toBeVisible();
  await page.getByTitle("Sign out").click();
  await expect(page.locator("h1")).toHaveText("Sign in");
  await login(page);
  await field("Verification code").fill(first);
  await click("Verify");
  await expect(page.getByRole("alert")).toContainText("already used");
  await field("Verification code").fill(next);
  await click("Verify");
  await expect(page.locator("nav")).toBeVisible();
  expect(errors).toEqual([]);
});
