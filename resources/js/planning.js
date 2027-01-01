export const iso = (d) => d.toISOString().slice(0, 10);
export function shiftDate(day, n) {
  const d = new Date(day);
  d.setUTCDate(d.getUTCDate() + n);
  return iso(d);
}
/** An instant as YYYY-MM-DDTHH:MM on the clock of a time zone. */
export function localTime(value, timeZone) {
  const fields = Object.fromEntries(
    new Intl.DateTimeFormat("en-GB", {
      timeZone,
      year: "numeric",
      month: "2-digit",
      day: "2-digit",
      hour: "2-digit",
      minute: "2-digit",
      hourCycle: "h23",
    })
      .formatToParts(
        new Date(value.replace(" ", "T").replace(/([+-]\d\d)$/, "$1:00")),
      )
      .map((x) => [x.type, x.value]),
  );
  return (
    [fields.year, fields.month, fields.day].join("-") +
    "T" +
    fields.hour +
    ":" +
    fields.minute
  );
}
export const minute = (s) => Number(s.slice(0, 2)) * 60 + Number(s.slice(3));
export const clock = (n) =>
  String(Math.floor(n / 60)).padStart(2, "0") +
  ":" +
  String(n % 60).padStart(2, "0");
export const hours = (n) => Number((n / 60).toFixed(2)) + "h";
export const weekday = (day) => new Date(day).getUTCDay() || 7;
export function pattern(shifts, id, i) {
  return (
    shifts.find((x) => x.worker === id && x.slot === "w" + i) ??
    (i > 5
      ? { start_minute: 0, end_minute: 0, reason: "Rest day" }
      : { start_minute: 480, end_minute: 960, reason: "Shift" })
  );
}
export function rosterGrid(
  { people, shifts, external },
  orders,
  team,
  days,
  omit,
) {
  const bookings = new Map();
  function add(id, b) {
    const key = id + "-" + b.planned_day;
    if (!bookings.has(key)) bookings.set(key, []);
    bookings.get(key).push(b);
  }
  for (const b of external) add(b.worker, b);
  for (const o of orders) {
    if (!o.planned_day || o.id === omit) continue;
    add(o.assignee, o);
    for (const t of team) if (t.order_id === o.id) add(t.user_id, o);
  }
  return people.map((person) => {
    const cells = days.map((day) => {
      const shift =
        shifts.find((x) => x.worker === person.id && x.slot === day) ??
        pattern(shifts, person.id, weekday(day));
      const items = (bookings.get(person.id + "-" + day) || []).sort(
        (a, b) => a.start_minute - b.start_minute,
      );
      const start = shift.start_minute,
        end = shift.end_minute;
      const booked = items.reduce(
        (s, o) =>
          s +
          Math.max(
            0,
            Math.min(end, o.start_minute + o.duration) -
              Math.max(start, o.start_minute),
          ),
        0,
      );
      return {
        day,
        start,
        end,
        items,
        capacity: end - start,
        booked,
        reason: shift.reason,
      };
    });
    return {
      ...person,
      cells,
      capacity: cells.reduce((s, c) => s + c.capacity, 0),
      booked: cells.reduce((s, c) => s + c.booked, 0),
    };
  });
}
// Find the first shared gap, without snapping partial-hour bookings to the grid.
export function firstGap(cells, length, earliest = 0) {
  if (!cells.length || !length || length < 1 || cells.some((x) => !x))
    return null;
  let cursor = Math.max(earliest, ...cells.map((x) => x.start));
  const limit = Math.min(...cells.map((x) => x.end));
  for (const o of cells
    .flatMap((x) => x.items)
    .sort((a, b) => a.start_minute - b.start_minute)) {
    if (cursor + length <= o.start_minute) break;
    cursor = Math.max(cursor, o.start_minute + o.duration);
  }
  return cursor + length <= limit ? cursor : null;
}
