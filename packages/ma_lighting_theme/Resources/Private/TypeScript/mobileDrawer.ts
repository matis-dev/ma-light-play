export function initMobileDrawer(root: ParentNode = document): () => void {
  const toggle = root.querySelector<HTMLButtonElement>("#mobile-menu-toggle");
  const drawerId = toggle?.getAttribute("aria-controls");
  const drawer = drawerId ? root.querySelector<HTMLElement>(`#${drawerId}`) : null;

  if (!toggle || !drawer) {
    return () => {};
  }

  const labelOpen = toggle.dataset.labelOpen ?? toggle.getAttribute("aria-label") ?? "Open menu";
  const labelClose = toggle.dataset.labelClose ?? "Close menu";
  const header = toggle.closest("header");

  const isOpen = (): boolean => toggle.getAttribute("aria-expanded") === "true";

  const open = (): void => {
    drawer.hidden = false;
    toggle.setAttribute("aria-expanded", "true");
    toggle.setAttribute("aria-label", labelClose);

    const firstFocusable = drawer.querySelector<HTMLElement>(
      'a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])',
    );
    if (firstFocusable) {
      firstFocusable.focus();
    } else {
      drawer.setAttribute("tabindex", "-1");
      drawer.focus();
    }
  };

  const close = (returnFocus: boolean): void => {
    drawer.hidden = true;
    toggle.setAttribute("aria-expanded", "false");
    toggle.setAttribute("aria-label", labelOpen);
    if (returnFocus) {
      toggle.focus();
    }
  };

  const onToggleClick = (): void => {
    if (isOpen()) {
      close(true);
    } else {
      open();
    }
  };

  const onKeyDown = (event: KeyboardEvent): void => {
    if (event.key === "Escape" && isOpen()) {
      event.preventDefault();
      close(true);
    }
  };

  const onDrawerClick = (event: MouseEvent): void => {
    const target = event.target as HTMLElement | null;
    if (target?.closest("a[href]")) {
      close(false);
    }
  };

  const onDocumentClick = (event: MouseEvent): void => {
    if (!isOpen()) {
      return;
    }
    const target = event.target as Node | null;
    if (target && header && !header.contains(target)) {
      close(false);
    }
  };

  toggle.addEventListener("click", onToggleClick);
  drawer.addEventListener("click", onDrawerClick);
  document.addEventListener("keydown", onKeyDown);
  document.addEventListener("click", onDocumentClick);

  return () => {
    toggle.removeEventListener("click", onToggleClick);
    drawer.removeEventListener("click", onDrawerClick);
    document.removeEventListener("keydown", onKeyDown);
    document.removeEventListener("click", onDocumentClick);
  };
}
