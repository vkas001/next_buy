#!/usr/bin/env node
/**
 * IRD PAN search sidecar.
 *
 * IRD (https://ird.gov.np/pan-search/) protects its PAN lookup with an
 * invisible reCAPTCHA whose token is bound to the ird.gov.np origin. A server
 * cannot mint a valid token, so instead we drive a real headless browser:
 * navigate to the search page, submit the PAN, and let Google's invisible
 * challenge run in-page. The page then calls /api/getPanSearch/; we intercept
 * that response and print it as JSON on stdout.
 *
 * Usage: node tools/ird-pan-search.mjs <pan> [headful]
 *
 * stdout: a single JSON object
 *   { "httpStatus": <number>, "body": <parsed IRD response|string> }
 * exit 0 always when a result was produced; non-zero only on infrastructure
 * failure (Playwright missing, browser launch failure, timeout).
 *
 * This file mirrors ibiz_frontend_v2/e2e_py/ conventions: it is a one-shot
 * automation (no step-by-step driver) and is invoked by the Laravel backend
 * through Symfony Process.
 */

import { chromium } from "playwright";

const PAN = process.argv[2];
const HEADFUL = process.argv[3] === "headful";
const PAN_SEARCH_URL = "https://ird.gov.np/pan-search/";
const USER_AGENT =
  "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 " +
  "(KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36";

function fail(message) {
  process.stdout.write(JSON.stringify({ error: message }));
  process.exit(1);
}

if (!PAN || !/^\d{9,10}$/.test(PAN)) {
  process.stdout.write(JSON.stringify({ error: "A valid 9-10 digit PAN is required." }));
  process.exit(2);
}

async function run() {
  const browser = await chromium.launch({ headless: !HEADFUL });
  try {
    const context = await browser.newContext({
      userAgent: USER_AGENT,
      locale: "en-US",
      viewport: { width: 1280, height: 900 },
    });
    const page = await context.newPage();

    let captured = null;
    page.on("response", async (response) => {
      if (!response.url().includes("/api/getPanSearch/")) return;
      try {
        const text = await response.text();
        let body;
        try {
          body = JSON.parse(text);
        } catch {
          body = text;
        }
        captured = { httpStatus: response.status(), body };
      } catch (err) {
        captured = { httpStatus: response.status(), body: null, error: String(err) };
      }
    });

    await page.goto(PAN_SEARCH_URL, { waitUntil: "domcontentloaded", timeout: 40000 });
    await page.fill("#pan", PAN);

    // Wait for Google's reCAPTCHA API to be ready; grecaptcha.execute() is the
    // page's own submit path and needs the api.js script fully loaded.
    await page
      .waitForFunction(() => typeof window.grecaptcha?.execute === "function", { timeout: 20000 })
      .catch(() => {});

    // The submit button is styled off-screen; invoke the page's own handler so
    // grecaptcha.execute() runs in-page and mints an origin-bound token.
    await page.evaluate(() => {
      const form = document.querySelector("form");
      if (typeof window.taxSearch === "function") {
        window.taxSearch({ preventDefault() {} });
      } else if (form) {
        form.requestSubmit();
      }
    });

    // Wait for the intercepted API response (recaptcha + request round-trip).
    const deadline = Date.now() + 20000;
    while (!captured && Date.now() < deadline) {
      await page.waitForTimeout(250);
    }

    if (!captured) {
      fail("IRD lookup timed out before the search response was received.");
      return;
    }

    process.stdout.write(JSON.stringify(captured));
    process.exit(0);
  } finally {
    await browser.close();
  }
}

run().catch((err) => fail(err?.message ? String(err.message) : String(err)));
