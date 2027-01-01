import { test, expect } from "@playwright/test";
import { createHash, randomBytes } from "node:crypto";
test.use({
  launchOptions: {
    executablePath: process.env.CHROMIUM || "/usr/bin/chromium",
  },
  baseURL: process.env.BASE_URL || "http://127.0.0.1:8080",
});
test.setTimeout(150000);
async function login(page) {
  await page.goto("/login");
  await page.locator("[type=email]").fill("admin@example.test");
  await page.locator("[type=password]").fill(process.env.TEST_PASSWORD);
  await page.getByRole("button", { name: "Sign in →" }).click();
  await expect(page.locator("nav")).toBeVisible({ timeout: 20000 });
}
test("stores, project charges, safety, personal reports and reconnect", async ({
  page,
  context,
}) => {
  page.setDefaultTimeout(12000);
  const errors = [];
  page.on("pageerror", (e) => errors.push(e.message));
  const click = (name) =>
    page
      .getByRole("button", { name, exact: true })
      .first()
      .click({ timeout: 12000 });
  await login(page);
  await click("Inventory");
  await page.locator(".module select").nth(1).selectOption("count");
  await page.getByLabel("Counted stock").fill("12");
  await click("Apply");
  await expect(page.locator(".module")).toContainText("Saved", {
    timeout: 15000,
  });
  await click("Projects");
  await page.getByLabel("Description", { exact: true }).fill("Field repair");
  await page.getByLabel("Rate (£)").fill("50");
  await click("Post £50.00");
  await expect(page.locator(".module")).toContainText("Field repair", {
    timeout: 15000,
  });
  await click("Compliance");
  await expect(page.locator(".module")).toContainText("Permit to work");
  await click("Reports");
  await page.getByLabel("View name").fill("Review");
  await click("Save view");
  await expect(
    page.getByRole("button", { name: "Review", exact: true }),
  ).toBeVisible({ timeout: 15000 });
  await click("My work");
  await expect(page.getByLabel("Field note")).toBeVisible();
  await context.setOffline(true);
  await page.getByLabel("Field note").fill("Offline pump check");
  await click("Save field note");
  await expect(page.locator(".module")).toContainText("1 pending");
  await context.setOffline(false);
  await expect(page.locator(".module")).toContainText("Synced 1", {
    timeout: 20000,
  });
  // A busy server keeps the update, explains why and retries by itself.
  await page.route("**/field/**", (route) => route.fulfill({ status: 503 }), {
    times: 1,
  });
  await page.getByLabel("Field note").fill("Busy server check");
  await click("Save field note");
  await expect(page.locator(".module")).toContainText("retried shortly");
  await expect(page.locator(".module")).toContainText("1 pending");
  await expect(page.locator(".module")).toContainText("Synced 1", {
    timeout: 25000,
  });
  expect(errors).toEqual([]);
});
test("OAuth consent, PKCE, scoped read and single use exchange", async ({
  page,
  baseURL,
}) => {
  test.skip(
    !process.env.TEST_OAUTH,
    "Requires the local test client registration",
  );
  await login(page);
  const verifier = randomBytes(40).toString("base64url"),
    challenge = createHash("sha256").update(verifier).digest("base64url");
  const client = {
    client_id: "local-test",
    redirect_uri: "https://client.example.test/callback",
  };
  const params = new URLSearchParams({
    ...client,
    code_challenge: challenge,
    code_challenge_method: "S256",
    response_type: "code",
    state: "local-test-state",
    scope: "cmms.read",
    resource: baseURL + "/mcp",
  });
  await page.route("https://client.example.test/**", (route) =>
    route.fulfill({ body: "Test redirect" }),
  );
  await page.goto("/oauth/authorize?" + params);
  await page.getByLabel("Assets", { exact: true }).check();
  await page.getByRole("button", { name: "Allow selected" }).click();
  await page.waitForURL("https://client.example.test/**");
  const q = new URL(page.url()).searchParams;
  expect(q.get("state")).toBe("local-test-state");
  const exchange = () =>
    page.request.post("/oauth/token", {
      form: {
        ...client,
        code: q.get("code"),
        grant_type: "authorization_code",
        code_verifier: verifier,
      },
    });
  const result = await exchange();
  expect(result.status()).toBe(200);
  const token = (await result.json()).access_token;
  expect((await exchange()).status()).toBe(400);
  const request = await page.request.post("/mcp", {
    headers: { Authorization: "Bearer " + token },
    data: { jsonrpc: "2.0", method: "tools/list", id: 1 },
  });
  expect((await request.json()).result.tools.map((x) => x.name)).toEqual([
    "search_assets",
  ]);
});

test("connector discovery matches the deployed origin", async ({
  request,
  baseURL,
}) => {
  test.skip(!process.env.TEST_OAUTH, "Requires enabled connector endpoints");
  for (const suffix of ["", "/mcp"]) {
    const response = await request.get(
      "/.well-known/oauth-protected-resource" + suffix,
    );
    expect(response.status()).toBe(200);
    expect(await response.json()).toMatchObject({
      resource: baseURL + "/mcp",
      authorization_servers: [baseURL],
    });
  }
  const server = await request.get("/.well-known/oauth-authorization-server");
  expect(server.status()).toBe(200);
  expect(await server.json()).toMatchObject({
    issuer: baseURL,
    authorization_endpoint: baseURL + "/oauth/authorize",
    token_endpoint: baseURL + "/oauth/token",
    code_challenge_methods_supported: ["S256"],
  });
});
