import { afterEach, describe, expect, it } from "vitest";
import { initMobileDrawer } from "../../packages/ma_lighting_theme/Resources/Private/TypeScript/mobileDrawer";

function mountHeader(withLinks = true): {
  toggle: HTMLButtonElement;
  drawer: HTMLElement;
  outside: HTMLButtonElement;
} {
  document.body.innerHTML = `
    <header>
      <button
        id="mobile-menu-toggle"
        type="button"
        aria-expanded="false"
        aria-controls="mobile-nav-drawer"
        aria-label="Open navigation menu"
        data-label-open="Open navigation menu"
        data-label-close="Close navigation menu"
      >Menu</button>
      <nav id="mobile-nav-drawer" hidden>
        ${withLinks ? '<a href="#grandma3">grandMA3</a><a href="#downloads">Downloads</a>' : ""}
      </nav>
    </header>
    <main><button id="outside" type="button">Outside</button></main>
  `;

  return {
    toggle: document.getElementById("mobile-menu-toggle") as HTMLButtonElement,
    drawer: document.getElementById("mobile-nav-drawer") as HTMLElement,
    outside: document.getElementById("outside") as HTMLButtonElement,
  };
}

describe("initMobileDrawer", () => {
  afterEach(() => {
    document.body.innerHTML = "";
  });

  it("opens on click, updates aria attributes, and moves focus to first link", () => {
    const { toggle, drawer } = mountHeader();
    const cleanup = initMobileDrawer(document);

    toggle.click();

    expect(drawer.hidden).toBe(false);
    expect(toggle.getAttribute("aria-expanded")).toBe("true");
    expect(toggle.getAttribute("aria-label")).toBe("Close navigation menu");
    expect(document.activeElement).toBe(drawer.querySelector("a"));

    cleanup();
  });

  it("closes on Escape and returns focus to the toggle button", () => {
    const { toggle, drawer } = mountHeader();
    const cleanup = initMobileDrawer(document);

    toggle.click();
    document.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape", bubbles: true }));

    expect(drawer.hidden).toBe(true);
    expect(toggle.getAttribute("aria-expanded")).toBe("false");
    expect(toggle.getAttribute("aria-label")).toBe("Open navigation menu");
    expect(document.activeElement).toBe(toggle);

    cleanup();
  });

  it("toggles closed on second button click and returns focus to trigger", () => {
    const { toggle, drawer } = mountHeader();
    const cleanup = initMobileDrawer(document);

    toggle.click();
    toggle.click();

    expect(drawer.hidden).toBe(true);
    expect(toggle.getAttribute("aria-expanded")).toBe("false");
    expect(document.activeElement).toBe(toggle);

    cleanup();
  });

  it("closes when an anchor link inside the drawer is activated", () => {
    const { toggle, drawer } = mountHeader();
    const cleanup = initMobileDrawer(document);

    toggle.click();
    const link = drawer.querySelector("a") as HTMLAnchorElement;
    link.click();

    expect(drawer.hidden).toBe(true);
    expect(toggle.getAttribute("aria-expanded")).toBe("false");

    cleanup();
  });

  it("closes when clicking outside the header", () => {
    const { toggle, drawer, outside } = mountHeader();
    const cleanup = initMobileDrawer(document);

    toggle.click();
    outside.click();

    expect(drawer.hidden).toBe(true);
    expect(toggle.getAttribute("aria-expanded")).toBe("false");

    cleanup();
  });

  it("focuses the drawer container when no focusable links exist", () => {
    const { toggle, drawer } = mountHeader(false);
    const cleanup = initMobileDrawer(document);

    toggle.click();

    expect(drawer.getAttribute("tabindex")).toBe("-1");
    expect(document.activeElement).toBe(drawer);

    cleanup();
  });

  it("ignores Escape and outside clicks while already closed, and keeps open on non-link drawer clicks", () => {
    const { toggle, drawer, outside } = mountHeader();
    const cleanup = initMobileDrawer(document);

    document.dispatchEvent(new KeyboardEvent("keydown", { key: "Escape", bubbles: true }));
    outside.click();
    expect(drawer.hidden).toBe(true);

    toggle.click();
    drawer.click();
    expect(drawer.hidden).toBe(false);
    expect(toggle.getAttribute("aria-expanded")).toBe("true");

    cleanup();
  });

  it("returns a safe no-op cleanup when markup is absent", () => {
    document.body.innerHTML = "<main></main>";
    const cleanup = initMobileDrawer(document);
    expect(() => cleanup()).not.toThrow();
  });
});
