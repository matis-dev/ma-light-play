import { afterEach, describe, expect, it } from "vitest";
import { initConsoleTabs } from "../../packages/ma_lighting_theme/Resources/Private/TypeScript/consoleTabs";

function mountTabs(): HTMLElement {
  document.body.innerHTML = `
    <div data-console-tabs>
      <div role="tablist" aria-label="grandMA3 models">
        <button type="button" role="tab" id="tab-0" aria-selected="true" tabindex="0" data-console-tab="fullsize">full-size</button>
        <button type="button" role="tab" id="tab-1" aria-selected="false" tabindex="-1" data-console-tab="light">light</button>
        <button type="button" role="tab" id="tab-2" aria-selected="false" tabindex="-1" data-console-tab="compact">compact XT</button>
      </div>
      <div role="tabpanel" id="panel-0" aria-labelledby="tab-0" tabindex="0" data-console-panel="fullsize">Full-size specs</div>
      <div role="tabpanel" id="panel-1" aria-labelledby="tab-1" hidden data-console-panel="light">Light specs</div>
      <div role="tabpanel" id="panel-2" aria-labelledby="tab-2" hidden data-console-panel="compact">Compact specs</div>
    </div>
  `;
  return document.querySelector("[data-console-tabs]") as HTMLElement;
}

describe("initConsoleTabs", () => {
  afterEach(() => {
    document.body.innerHTML = "";
  });

  it("activates clicked tab, updates roving tabindex, and reveals matching panel", () => {
    const root = mountTabs();
    const cleanup = initConsoleTabs(document);

    const lightTab = root.querySelector("#tab-1") as HTMLButtonElement;
    const fullPanel = root.querySelector("#panel-0") as HTMLElement;
    const lightPanel = root.querySelector("#panel-1") as HTMLElement;

    lightTab.click();

    expect(lightTab.getAttribute("aria-selected")).toBe("true");
    expect(lightTab.getAttribute("tabindex")).toBe("0");
    expect(root.querySelector("#tab-0")?.getAttribute("aria-selected")).toBe("false");
    expect(root.querySelector("#tab-0")?.getAttribute("tabindex")).toBe("-1");
    expect(fullPanel.hidden).toBe(true);
    expect(fullPanel.hasAttribute("tabindex")).toBe(false);
    expect(lightPanel.hidden).toBe(false);
    expect(lightPanel.getAttribute("tabindex")).toBe("0");

    cleanup();
  });

  it("navigates with ArrowRight and ArrowLeft with wrap-around and moves focus", () => {
    const root = mountTabs();
    const cleanup = initConsoleTabs(document);

    const tab0 = root.querySelector("#tab-0") as HTMLButtonElement;
    const tab1 = root.querySelector("#tab-1") as HTMLButtonElement;
    const tab2 = root.querySelector("#tab-2") as HTMLButtonElement;

    tab0.focus();
    tab0.dispatchEvent(new KeyboardEvent("keydown", { key: "ArrowRight", bubbles: true }));
    expect(document.activeElement).toBe(tab1);
    expect(tab1.getAttribute("aria-selected")).toBe("true");

    tab1.dispatchEvent(new KeyboardEvent("keydown", { key: "ArrowLeft", bubbles: true }));
    expect(document.activeElement).toBe(tab0);

    tab0.dispatchEvent(new KeyboardEvent("keydown", { key: "ArrowLeft", bubbles: true }));
    expect(document.activeElement).toBe(tab2);
    expect((root.querySelector("#panel-2") as HTMLElement).hidden).toBe(false);

    cleanup();
  });

  it("jumps to first and last tab on Home and End keys", () => {
    const root = mountTabs();
    const cleanup = initConsoleTabs(document);

    const tab0 = root.querySelector("#tab-0") as HTMLButtonElement;
    const tab2 = root.querySelector("#tab-2") as HTMLButtonElement;

    tab0.focus();
    tab0.dispatchEvent(new KeyboardEvent("keydown", { key: "End", bubbles: true }));
    expect(document.activeElement).toBe(tab2);
    expect(tab2.getAttribute("aria-selected")).toBe("true");

    tab2.dispatchEvent(new KeyboardEvent("keydown", { key: "Home", bubbles: true }));
    expect(document.activeElement).toBe(tab0);
    expect(tab0.getAttribute("aria-selected")).toBe("true");

    cleanup();
  });

  it("ignores non-navigation keys, non-tab clicks/keydowns, and handles containers with zero tabs safely", () => {
    const root = mountTabs();
    const empty = document.createElement("div");
    empty.setAttribute("data-console-tabs", "");
    document.body.appendChild(empty);

    const tablist = root.querySelector('[role="tablist"]') as HTMLElement;
    const spacer = document.createElement("span");
    tablist.appendChild(spacer);

    const cleanup = initConsoleTabs(document);
    const tab0 = root.querySelector("#tab-0") as HTMLButtonElement;
    tab0.scrollIntoView = () => {};

    spacer.click();
    spacer.dispatchEvent(new KeyboardEvent("keydown", { key: "ArrowRight", bubbles: true }));
    tab0.dispatchEvent(new KeyboardEvent("keydown", { key: "a", bubbles: true }));
    tab0.click();

    expect(tab0.getAttribute("aria-selected")).toBe("true");
    expect(() => cleanup()).not.toThrow();
  });
});
