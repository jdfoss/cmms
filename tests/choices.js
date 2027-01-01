import { expect } from "@playwright/test";
export async function chooseRequired(dialog) {
  for (const select of await dialog.locator("select[required]").all()) {
    if (await select.inputValue()) continue;
    if (await select.isVisible()) await select.selectOption({ index: 1 });
    else {
      const input = select.locator("xpath=preceding-sibling::input[@list][1]");
      const value = await input.evaluate((el) => el.list.options[0].value);
      await input.fill(value);
      await expect(select).not.toHaveValue("");
    }
  }
}
export async function choose(select, criteria) {
  await select.waitFor({ state: "attached" });
  if (await select.isVisible()) return select.selectOption(criteria);
  const input = select.locator("xpath=preceding-sibling::input[@list][1]");
  const value = await select.evaluate((el, c) => {
    const o = Array.from(el.options).find((o) =>
      typeof c === "string"
        ? o.value === c
        : o.index === c.index || o.label === c.label,
    );
    return [o.text + " · #" + o.value, o.value];
  }, criteria);
  await input.fill(value[0]);
  await expect(select).toHaveValue(value[1]);
}
