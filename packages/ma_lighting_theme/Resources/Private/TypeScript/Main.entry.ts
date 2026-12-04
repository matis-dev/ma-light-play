import { initConsoleTabs } from "./consoleTabs";
import { initMobileDrawer } from "./mobileDrawer";

function bootstrap(): void {
  document.documentElement.classList.add("js-ready");
  initMobileDrawer(document);
  initConsoleTabs(document);
}

if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", bootstrap, { once: true });
} else {
  bootstrap();
}
