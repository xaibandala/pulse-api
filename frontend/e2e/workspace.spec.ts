import { test, expect } from "@playwright/test";
test("developer creates resources, manages keys and sees protected empty analytics", async ({
  page,
}) => {
  const name = `Test ${Date.now()}`;
  await page.goto("/");
  await page.getByRole("button", { name: "Create an account" }).click();
  await page.getByLabel("Full name", { exact: true }).fill(name);
  await page.getByLabel("Email address").fill(`test${Date.now()}@example.com`);
  await page.getByLabel("Password", { exact: true }).fill("SecureTest2026!");
  await page.getByLabel("Confirm password").fill("SecureTest2026!");
  await page
    .getByRole("button", { name: "Create account", exact: true })
    .click();
  await expect(page.getByRole("heading", { name: "Dashboard" })).toBeVisible();
  await expect(
    page.getByText("Your monitoring workspace is ready"),
  ).toBeVisible();
  await page.getByRole("link", { name: "Projects", exact: true }).click();
  await page
    .getByRole("button", { name: "Create project", exact: true })
    .click();
  await page.getByLabel("Project name").fill(name);
  await page.getByRole("button", { name: "Save changes" }).click();
  await expect(page.getByRole("rowheader", { name })).toBeVisible();
  await page.getByRole("link", { name: "API Endpoints", exact: true }).click();
  await page.getByRole("button", { name: "Add endpoint", exact: true }).click();
  await page.getByLabel("Endpoint name").fill("Public health");
  await page.getByLabel("Public endpoint URL").fill("http://127.0.0.1");
  await page.getByLabel("Monitoring active").uncheck();
  await page.getByRole("button", { name: "Save changes" }).click();
  await expect(
    page.getByText("Only permitted public HTTP(S) targets", { exact: false }),
  ).toBeVisible();
  await page.getByLabel("Public endpoint URL").fill("https://8.8.8.8/");
  await page.getByRole("button", { name: "Save changes" }).click();
  await expect(
    page.getByRole("rowheader", { name: "GET Public health" }),
  ).toBeVisible();
  await page.getByRole("link", { name: "API Keys", exact: true }).click();
  await page.getByRole("button", { name: "Generate key", exact: true }).click();
  await page.getByLabel("Key name").fill("Test integration");
  await page.getByRole("button", { name: "Save changes" }).click();
  await expect(
    page.getByRole("heading", { name: "Copy your new API key" }),
  ).toBeVisible();
  await expect(page.locator(".secret-value")).toHaveText(
    /^pulse_[a-f0-9]{64}$/,
  );
  await page.getByRole("button", { name: "Close dialog" }).click();
  await page.getByRole("button", { name: "Revoke Test integration" }).click();
  await page.getByRole("button", { name: "Confirm revocation" }).click();
  await expect(page.getByText("Test integration", { exact: true })).toHaveCount(
    0,
  );
  await page.getByRole("link", { name: "Settings", exact: true }).click();
  await page.getByRole("button", { name: "Edit profile" }).click();
  await page.getByLabel("Full name", { exact: true }).fill(`${name} Updated`);
  await page.getByRole("button", { name: "Save changes" }).click();
  await expect(page.getByRole("dialog")).toHaveCount(0);
  await page.getByRole("link", { name: "Projects", exact: true }).click();
  await page.getByRole("button", { name: `Delete ${name}` }).click();
  await page.getByRole("button", { name: "Confirm deletion" }).click();
  await expect(page.getByRole("rowheader", { name })).toHaveCount(0);
  await page.getByRole("button", { name: "Sign out" }).click();
  const signOutDialog = page.getByRole("dialog");
  await expect(signOutDialog).toContainText("Are you sure you want to sign out");
  await signOutDialog.getByRole("button", { name: "Cancel" }).click();
  await expect(signOutDialog).toHaveCount(0);
  await expect(page.getByRole("button", { name: "Sign out" })).toBeVisible();
  await page.getByRole("button", { name: "Sign out" }).click();
  await page
    .getByRole("dialog")
    .getByRole("button", { name: "Sign out" })
    .click();
  await expect(
    page.getByRole("heading", { name: "Welcome back" }),
  ).toBeVisible();
});
test("seeded dashboard renders on desktop and mobile with live backend data", async ({
  page,
}) => {
  const errors: string[] = [];
  page.on("pageerror", (e) => errors.push(e.message));
  await page.setViewportSize({ width: 1440, height: 1050 });
  await page.goto("/");
  await page.getByLabel("Email address").fill("demo@pulseapi.dev");
  await page.getByLabel("Password", { exact: true }).fill("PulseDemo2026!");
  await page.getByRole("button", { name: "Sign in to PulseAPI" }).click();
  await expect(page.getByRole("heading", { name: "Dashboard" })).toBeVisible();
  await expect(page.locator(".stat-card").first()).toBeVisible();
  expect(
    Number(
      await page.locator(".stat-card").first().locator("strong").innerText(),
    ),
  ).toBeGreaterThanOrEqual(6);
  await expect(page.locator(".recharts-area").first()).toBeVisible();
  await expect(page.locator(".endpoints-panel .cell-name")).toHaveCount(5);
  await page.screenshot({
    path: "../docs/dashboard-desktop.png",
    fullPage: true,
  });
  await page.getByRole("button", { name: "Switch to dark mode" }).click();
  await expect(page.locator("html")).toHaveAttribute("data-theme", "dark");
  await expect(page.locator("body")).toHaveCSS("color", "rgb(225, 235, 229)");
  await expect(page.locator("body")).toHaveCSS("background-color", "rgb(16, 22, 21)");
  await page.screenshot({ path: "../docs/dashboard-dark.png", fullPage: true });
  await page.setViewportSize({ width: 390, height: 844 });
  await expect(
    page.getByRole("button", { name: "Toggle navigation" }),
  ).toBeVisible();
  await page.screenshot({
    path: "../docs/dashboard-mobile.png",
    fullPage: true,
  });
  expect(
    await page.evaluate(
      () => document.documentElement.scrollWidth <= window.innerWidth,
    ),
  ).toBe(true);
  await page.getByRole("button", { name: "Toggle navigation" }).click();
  await page.getByRole("link", { name: "Request Logs", exact: true }).click();
  await expect(
    page.getByRole("heading", { name: "Request logs" }),
  ).toBeVisible();
  expect(errors).toEqual([]);
});
