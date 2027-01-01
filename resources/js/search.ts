import type { ObjectDirective } from "vue";
type Item = { id: number; name: string; sku?: string; available?: number };
type Source = { site: number; type: string; items: Item[] };
type Control = {
  input: HTMLInputElement;
  list: HTMLDataListElement;
  source?: Source;
  results: Map<string, Item>;
  timer?: number;
  controller?: AbortController;
};
const pairs = new WeakMap<HTMLSelectElement, Control>();
let serial = 0;
const label = (o: HTMLOptionElement) =>
  o?.value ? o.text + " · #" + o.value : "";
function refresh(el: HTMLSelectElement) {
  const { input, list, source } = pairs.get(el)!;
  el.hidden = !!source || el.options.length >= 10;
  if (!el.hidden) {
    input.remove();
    list.remove();
    return;
  }
  if (!input.parentNode) el.before(input, list);
  input.disabled = el.disabled;
  input.required = el.required;
  if (document.activeElement !== input) {
    input.value = label(el.options[el.selectedIndex]);
    input.setCustomValidity("");
  }
  if (document.activeElement !== input || !source)
    list.replaceChildren(
      ...Array.from(el.options, label)
        .filter(Boolean)
        .map((x) => new Option(x, x)),
    );
}
async function lookup(c: Control, term: string) {
  const { source, input, list } = c;
  if (!source) return;
  const controller = (c.controller = new AbortController());
  try {
    const res = await fetch(
      "/lookup/" +
        source.site +
        "/" +
        source.type +
        "?q=" +
        encodeURIComponent(term),
      { signal: controller.signal, headers: { Accept: "application/json" } },
    );
    if (!res.ok) throw Error();
    const rows: Item[] = await res.json();
    if (input.value !== term || controller.signal.aborted) return;
    c.results.clear();
    for (const x of rows)
      c.results.set(
        x.name +
          (x.sku ? " · " + x.sku + " · " + x.available + " available" : "") +
          " · #" +
          x.id,
        x,
      );
    const exact = [...c.results.entries()].filter(
      ([, x]) => x.name.trim().toLowerCase() === term.trim().toLowerCase(),
    );
    if (exact.length === 1) {
      input.value = exact[0][0];
      input.dispatchEvent(new Event("input"));
      return;
    }
    list.replaceChildren(
      ...Array.from(c.results.keys(), (text) => new Option(text, text)),
    );
  } catch {
    if (!controller.signal.aborted)
      input.setCustomValidity("Search unavailable. Please retry.");
  }
}
export const search: ObjectDirective<HTMLSelectElement, Source | undefined> = {
  mounted(el, binding) {
    const input = document.createElement("input"),
      list = document.createElement("datalist");
    list.id = "choices-" + ++serial;
    input.setAttribute("list", list.id);
    input.type = "search";
    input.placeholder = "Type to search…";
    input.setAttribute(
      "aria-label",
      el.getAttribute("aria-label") ||
        el.closest("label")?.firstChild?.textContent?.trim() ||
        "Choose an option",
    );
    const c: Control = {
      input,
      list,
      source: binding.value,
      results: new Map(),
    };
    input.onfocus = () => input.select();
    input.oninput = () => {
      clearTimeout(c.timer);
      c.controller?.abort();
      const item = c.results.get(input.value);
      let match = Array.from(el.options).find((o) =>
        item
          ? o.value === String(item.id)
          : o.value && input.value === label(o),
      );
      if (!match && !c.source && input.value.trim()) {
        const exact = Array.from(el.options).filter(
          (o) =>
            o.value &&
            o.text.split(" · ")[0].trim().toLowerCase() ===
              input.value.trim().toLowerCase(),
        );
        if (exact.length === 1) match = exact[0];
      }
      if (item && !match) {
        match = new Option(item.name, String(item.id));
        Object.assign(match, { _value: item.id });
        el.add(match);
        if (!c.source?.items.some((x) => x.id === item.id))
          c.source?.items.push(item);
      }
      if (!match && input.value) {
        input.setCustomValidity("Select a matching option");
        if (c.source)
          c.timer = window.setTimeout(() => lookup(c, input.value), 220);
        return;
      }
      input.setCustomValidity("");
      el.selectedIndex =
        match?.index ?? Array.from(el.options).findIndex((o) => !o.value);
      el.dispatchEvent(new Event("change", { bubbles: true }));
    };
    pairs.set(el, c);
    refresh(el);
  },
  updated(el, binding) {
    pairs.get(el)!.source = binding.value;
    refresh(el);
  },
  beforeUnmount(el) {
    const c = pairs.get(el);
    clearTimeout(c?.timer);
    c?.controller?.abort();
    c?.input.remove();
    c?.list.remove();
    pairs.delete(el);
  },
};
