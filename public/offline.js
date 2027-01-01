const form = document.querySelector("form"),
  jobs = form.querySelector("select"),
  note = form.querySelector("textarea"),
  message = document.querySelector("[role=status]");
const saved = JSON.parse(localStorage.getItem("jdoss-offline") || "null");
if (saved?.orders.length) {
  for (const id of saved.orders)
    jobs.add(new Option("Site " + saved.site + " · WO-" + id, id));
  form.hidden = false;
  message.textContent = "Saved for employee #" + saved.owner;
  form.onsubmit = (e) => {
    e.preventDefault();
    if (!note.value.trim()) return;
    try {
      const key = "jdoss-field-" + saved.owner + "-" + saved.site;
      const items = JSON.parse(localStorage.getItem(key) || "[]");
      items.push({
        owner: saved.owner,
        order: Number(jobs.value),
        operation: crypto.randomUUID(),
        action: "note",
        body: note.value,
      });
      localStorage.setItem(key, JSON.stringify(items));
      note.value = "";
      message.textContent = "Saved on this device";
    } catch {
      message.textContent = "Could not save. Check browser storage.";
    }
  };
}
