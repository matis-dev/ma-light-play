export function initConsoleTabs(root: ParentNode = document): () => void {
  const containers = Array.from(root.querySelectorAll<HTMLElement>("[data-console-tabs]"));
  const cleanups: Array<() => void> = [];

  for (const container of containers) {
    const tabs = Array.from(container.querySelectorAll<HTMLButtonElement>('[role="tab"]'));
    const panels = Array.from(container.querySelectorAll<HTMLElement>('[role="tabpanel"]'));

    if (tabs.length === 0) {
      continue;
    }

    const activate = (nextIndex: number, moveFocus: boolean): void => {
      const targetTab = tabs[nextIndex] as HTMLButtonElement;
      const targetKey = targetTab.dataset.consoleTab;

      for (const tab of tabs) {
        const active = tab === targetTab;
        tab.setAttribute("aria-selected", active ? "true" : "false");
        tab.setAttribute("tabindex", active ? "0" : "-1");
      }

      for (const panel of panels) {
        const match = panel.dataset.consolePanel === targetKey;
        panel.hidden = !match;
        if (match) {
          panel.setAttribute("tabindex", "0");
        } else {
          panel.removeAttribute("tabindex");
        }
      }

      if (moveFocus) {
        targetTab.focus();
      }
      if (typeof targetTab.scrollIntoView === "function") {
        targetTab.scrollIntoView({ block: "nearest", inline: "nearest" });
      }
    };

    const onClick = (event: MouseEvent): void => {
      const clicked = (event.target as HTMLElement | null)?.closest<HTMLButtonElement>(
        '[role="tab"]',
      );
      if (!clicked) {
        return;
      }
      const index = tabs.indexOf(clicked);
      if (index !== -1) {
        activate(index, false);
      }
    };

    const onKeyDown = (event: KeyboardEvent): void => {
      const activeTab = (event.target as HTMLElement | null)?.closest<HTMLButtonElement>(
        '[role="tab"]',
      );
      if (!activeTab) {
        return;
      }
      const currentIndex = tabs.indexOf(activeTab);
      if (currentIndex === -1) {
        return;
      }

      let nextIndex: number | null = null;
      if (event.key === "ArrowRight") {
        nextIndex = (currentIndex + 1) % tabs.length;
      } else if (event.key === "ArrowLeft") {
        nextIndex = (currentIndex - 1 + tabs.length) % tabs.length;
      } else if (event.key === "Home") {
        nextIndex = 0;
      } else if (event.key === "End") {
        nextIndex = tabs.length - 1;
      }

      if (nextIndex !== null) {
        event.preventDefault();
        activate(nextIndex, true);
      }
    };

    const tablist = container.querySelector<HTMLElement>('[role="tablist"]');
    const listenerTarget = tablist ?? container;
    listenerTarget.addEventListener("click", onClick);
    listenerTarget.addEventListener("keydown", onKeyDown);

    cleanups.push(() => {
      listenerTarget.removeEventListener("click", onClick);
      listenerTarget.removeEventListener("keydown", onKeyDown);
    });
  }

  return () => {
    for (const cleanup of cleanups) {
      cleanup();
    }
  };
}
