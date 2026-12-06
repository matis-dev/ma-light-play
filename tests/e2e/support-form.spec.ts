import { readdirSync, statSync } from "node:fs";
import { join } from "node:path";
import { type APIRequestContext, type Page, expect, test } from "@playwright/test";

const MAILPIT = process.env.MAILPIT_URL ?? "http://localhost:8025";
const MAX_UPLOAD_BYTES = 15 * 1024 * 1024;

interface MailpitSummary {
  ID: string;
  Subject: string;
  Attachments: number;
}

const uniqueToken = () => `T${Date.now()}${Math.random().toString(36).slice(2, 8)}`;

async function findMails(request: APIRequestContext, token: string): Promise<MailpitSummary[]> {
  const res = await request.get(`${MAILPIT}/api/v1/search?query=${encodeURIComponent(token)}`);
  expect(res.ok(), "Mailpit must be running (docker compose up -d)").toBe(true);
  return ((await res.json()) as { messages: MailpitSummary[] }).messages;
}

function filesNamed(dir: string, needle: string): string[] {
  const hits: string[] = [];
  for (const entry of readdirSync(dir)) {
    const full = join(dir, entry);
    if (statSync(full).isDirectory()) {
      hits.push(...filesNamed(full, needle));
    } else if (entry.includes(needle)) {
      hits.push(full);
    }
  }
  return hits;
}

async function fillValidRequest(
  page: Page,
  token: string,
  message = "Console freezes when loading a showfile.",
) {
  await page.locator('[data-field="category"] select').selectOption("grandMA3");
  await page.locator('[data-field="softwareVersion"] input').fill("2.3.1");
  await page.locator('[data-field="message"] textarea').fill(message);
  await page.locator('[data-field="lastName"] input').fill(token);
  await page.locator('[data-field="firstName"] input').fill("Alex");
  await page.locator('[data-field="country"] select').selectOption("DE");
  await page.locator('[data-field="email"] input').fill("alex@example.com");
  await page.locator('[data-field="privacy"] input[type="checkbox"]').check();
}

const submit = (page: Page) => page.locator(".vantage-form__actions button[type='submit']").click();

test.describe("Support request form", () => {
  test("valid request with txt attachment shows a focused confirmation and delivers one email with the attachment", async ({
    page,
    request,
  }) => {
    const token = uniqueToken();
    await page.goto("/support/request");
    await fillValidRequest(page, token);
    await page.locator('[data-field="attachment"] input[type="file"]').setInputFiles({
      name: `log-${token}.txt`,
      mimeType: "text/plain",
      buffer: Buffer.from("showfile log"),
    });
    await submit(page);

    const heading = page.locator("[data-form-confirmation] h2");
    await expect(heading).toHaveText("Request sent");
    await expect(heading).toBeFocused();

    await expect.poll(async () => (await findMails(request, token)).length).toBe(1);
    const mail = (await findMails(request, token))[0];
    expect(mail?.Subject).toBe("Support request: grandMA3");
    expect(mail?.Attachments).toBe(1);
  });

  test("uploaded attachment is stored outside the web root, never in public fileadmin", async ({
    page,
  }) => {
    const token = uniqueToken();
    await page.goto("/support/request");
    await fillValidRequest(page, token);
    await page.locator('[data-field="attachment"] input[type="file"]').setInputFiles({
      name: `trace-${token}.txt`,
      mimeType: "text/plain",
      buffer: Buffer.from("trace"),
    });
    await submit(page);
    await expect(page.locator("[data-form-confirmation]")).toBeVisible();

    expect(filesNamed(join(process.cwd(), "public/fileadmin"), token)).toEqual([]);
    expect(filesNamed(join(process.cwd(), "var/form-uploads/support"), token)).toHaveLength(1);
  });

  test("upload whose private folder is missing is refused instead of landing in public fileadmin", async ({
    page,
  }) => {
    const token = uniqueToken();
    await page.goto("/e2e-upload-guard");
    await page.locator('[data-field="attachment"] input[type="file"]').setInputFiles({
      name: `orphan-${token}.txt`,
      mimeType: "text/plain",
      buffer: Buffer.from("orphan"),
    });
    await page.locator(".vantage-form__actions button[type='submit']").click();

    await expect(page.getByText("This section could not be completed.")).toBeVisible();
    await expect(page.locator("[data-form-confirmation]")).toHaveCount(0);
    expect(filesNamed(join(process.cwd(), "public/fileadmin"), token)).toEqual([]);
  });

  test("German request shows the German confirmation", async ({ page, request }) => {
    const token = uniqueToken();
    await page.goto("/de/support/anfrage");
    await expect(page.locator(".vantage-form__actions button")).toHaveText("Anfrage senden");
    await fillValidRequest(page, token);
    await submit(page);

    await expect(page.locator("[data-form-confirmation] h2")).toHaveText("Anfrage gesendet");
    await expect.poll(async () => (await findMails(request, token)).length).toBe(1);
  });

  test("server-side errors list in a focused summary and mark fields aria-invalid with a described error", async ({
    page,
  }) => {
    await page.goto("/support/request");
    await page.locator("form.vantage-form").evaluate((form) => {
      (form as HTMLFormElement).noValidate = true;
    });
    await submit(page);

    const summary = page.locator("[data-form-error-summary]");
    await expect(summary).toBeFocused();
    await expect(summary.locator("li")).toHaveCount(8);
    await expect(summary.locator("a").first()).toHaveAttribute(
      "href",
      /#support-request-\d+-category$/,
    );

    const lastName = page.locator('[data-field="lastName"] input');
    await expect(lastName).toHaveAttribute("aria-invalid", "true");
    const errorId = (await lastName.getAttribute("aria-describedby")) as string;
    await expect(page.locator(`[id="${errorId}"]`)).toHaveText(
      "This field is required. Please fill it in.",
    );
  });

  test("svg upload with an onload script is rejected and sends no email", async ({
    page,
    request,
  }) => {
    const token = uniqueToken();
    await page.goto("/support/request");
    await fillValidRequest(page, token);
    await page.locator('[data-field="attachment"] input[type="file"]').setInputFiles({
      name: `diagram-${token}.svg`,
      mimeType: "image/svg+xml",
      buffer: Buffer.from('<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"></svg>'),
    });
    await submit(page);

    await expect(page.locator('[data-field="attachment"] input')).toHaveAttribute(
      "aria-invalid",
      "true",
    );
    await expect(page.locator("[data-form-confirmation]")).toHaveCount(0);
    expect(await findMails(request, token)).toEqual([]);
  });

  test("upload of 15 MB + 1 byte is rejected and sends no email", async ({ page, request }) => {
    const token = uniqueToken();
    await page.goto("/support/request");
    await fillValidRequest(page, token);
    await page.locator('[data-field="attachment"] input[type="file"]').setInputFiles({
      name: `big-${token}.txt`,
      mimeType: "text/plain",
      buffer: Buffer.alloc(MAX_UPLOAD_BYTES + 1, "a"),
    });
    await submit(page);

    await expect(page.locator('[data-field="attachment"] .vantage-field__error')).toContainText(
      "larger than",
    );
    expect(await findMails(request, token)).toEqual([]);
  });

  test("filled honeypot on the first POST sends no email", async ({ page, request }) => {
    const token = uniqueToken();
    await page.goto("/support/request");
    await fillValidRequest(page, token);
    await page.locator('form.vantage-form input[name$="[website]"]').evaluate((input) => {
      (input as HTMLInputElement).value = "bot";
    });
    await submit(page);

    await expect(page.locator("[data-form-confirmation]")).toHaveCount(0);
    expect(await findMails(request, token)).toEqual([]);
  });

  test("a forged category value is rejected server-side and sends no email", async ({
    page,
    request,
  }) => {
    const token = uniqueToken();
    await page.goto("/support/request");
    await fillValidRequest(page, token);
    await page.locator('[data-field="category"] select').evaluate((select) => {
      const option = (select as HTMLSelectElement).selectedOptions[0];
      if (option) option.value = "forged subject text";
    });
    await submit(page);

    await expect(page.locator('[data-field="category"] select')).toHaveAttribute(
      "aria-invalid",
      "true",
    );
    await expect(page.locator('[data-field="category"] .vantage-field__error')).toHaveText(
      "Choose one of the listed options.",
    );
    await expect(page.locator("[data-form-confirmation]")).toHaveCount(0);
    expect(await findMails(request, token)).toEqual([]);
  });

  test("script markup in the request text arrives escaped in the email HTML", async ({
    page,
    request,
  }) => {
    const token = uniqueToken();
    await page.goto("/support/request");
    await fillValidRequest(page, token, "<script>alert(1)</script>");
    await submit(page);
    await expect(page.locator("[data-form-confirmation]")).toBeVisible();

    await expect.poll(async () => (await findMails(request, token)).length).toBe(1);
    const mail = (await findMails(request, token))[0];
    expect(mail, "the request email must exist").toBeDefined();
    const detail = (await (await request.get(`${MAILPIT}/api/v1/message/${mail?.ID}`)).json()) as {
      HTML: string;
    };
    expect(detail.HTML).toContain("&lt;script&gt;alert(1)&lt;/script&gt;");
    expect(detail.HTML).not.toContain("<script>alert(1)</script>");
  });

  test("every field is reachable by keyboard in visual order", async ({ page }) => {
    await page.goto("/support/request");
    const order = await page
      .locator("form.vantage-form [data-field]")
      .evaluateAll((fields) => fields.map((field) => field.getAttribute("data-field")));
    await page.locator('[data-field="category"] select').focus();
    for (const field of order.slice(1)) {
      await page.keyboard.press("Tab");
      if (field === "privacy") {
        await expect(page.locator('[data-field="privacy"] input[type="checkbox"]')).toBeFocused();
        await page.keyboard.press("Tab");
        await expect(page.locator('[data-field="privacy"] a')).toBeFocused();
        await expect(page.locator('[data-field="privacy"] a')).toHaveAttribute(
          "href",
          /\/privacy$/,
        );
        continue;
      }
      await expect(
        page.locator(`[data-field="${field}"] :is(input:not([type=hidden]), select, textarea)`),
      ).toBeFocused();
    }
    await page.keyboard.press("Tab");
    await expect(page.locator(".vantage-form__actions button")).toBeFocused();
  });
});

test.describe("Support request form without JavaScript", () => {
  test.use({ javaScriptEnabled: false });

  test("submission works with JavaScript disabled", async ({ page, request }) => {
    const token = uniqueToken();
    await page.goto("/support/request");
    await fillValidRequest(page, token);
    await submit(page);

    await expect(page.locator("[data-form-confirmation]")).toBeVisible();
    await expect.poll(async () => (await findMails(request, token)).length).toBe(1);
  });
});
