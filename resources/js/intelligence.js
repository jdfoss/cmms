import { analyse } from "./downtime.js";
const day = 86400000;
const sum = (a, key) => a.reduce((n, x) => n + Number(x[key] || 0), 0);
const ratio = (n, d) => (d ? ((100 * n) / d).toFixed(1) + "%" : "—");
export function metrics(t, from, to, asset, now = Date.now()) {
  const start = Date.parse(from),
    end = Math.min(now, Date.parse(to) + day);
  if (!(end > start)) return null;
  const selected = (x) => !asset || x.asset_id === asset;
  const within = (x) => Date.parse(x) >= start && Date.parse(x) < end;
  const jobs = t.orders.filter(selected);
  const done = jobs.filter((x) => within(x.completed_at));
  const due = jobs.filter((x) => x.plan_id && within(x.due));
  const planned = jobs.filter((x) => within(x.planned_day));
  const repairs = done.filter((x) => x.kind === "Reactive" && x.hours != null);
  const h = sum(done, "hours");
  const periods = new Map();
  let required = 0;
  for (const a of t.assets.filter((a) => !asset || a.id === asset)) {
    const first = Math.max(
      start,
      a.commissioned ? Date.parse(a.commissioned) : start,
    );
    const last = Math.min(end, a.retired ? Date.parse(a.retired) : end);
    if (last > first) {
      periods.set(a.id, [first, last]);
      required += (last - first) / 36e5;
    }
  }
  const events = t.downtime
    .filter((x) => periods.has(x.asset_id))
    .map((x) => {
      const [a, b] = periods.get(x.asset_id);
      return {
        ...x,
        started: new Date(Math.max(a, Date.parse(x.started))).toISOString(),
        ended: new Date(
          Math.min(b, x.ended ? Date.parse(x.ended) : now),
        ).toISOString(),
      };
    });
  const loss = analyse(events),
    failures = analyse(
      events.filter((x) => x.classification === "Unplanned"),
    ).ranked.reduce((n, x) => n + x.stops, 0);
  const uptime = Math.max(0, required - loss.hours);
  const totals = [
    ["Jobs completed", done.length],
    [
      "PPM on time",
      ratio(
        due.filter(
          (x) => x.completed_at && x.completed_at.slice(0, 10) <= x.due,
        ).length,
        due.length,
      ),
    ],
    [
      "Schedule adherence",
      ratio(
        planned.filter((x) => x.completed_at?.slice(0, 10) === x.planned_day)
          .length,
        planned.length,
      ),
    ],
    [
      "Preventative hours",
      ratio(
        sum(
          done.filter((x) => x.kind === "Preventative"),
          "hours",
        ),
        h,
      ),
    ],
    ["Availability", ratio(uptime, required)],
    ["Unplanned stops", failures],
    ["MTBF estimate", failures ? (uptime / failures).toFixed(2) + " h" : "—"],
    [
      "Average reactive labour",
      repairs.length
        ? (sum(repairs, "hours") / repairs.length).toFixed(2) + " h"
        : "—",
    ],
    ["Downtime", loss.hours.toFixed(2) + " h"],
    ["Labour", h.toFixed(2) + " h"],
    ["Open now", jobs.filter((x) => !x.completed_at).length],
    [
      "Backlog now",
      sum(
        jobs.filter((x) => !x.completed_at),
        "estimate",
      ).toFixed(2) + " h",
    ],
  ];
  const ids = new Set(done.map((x) => x.id));
  if (t.costs)
    totals.push([
      "Completed job costs",
      "£" +
        sum(
          t.costs.filter((x) => ids.has(x.id)),
          "total",
        ).toFixed(2),
    ]);
  const groups = {};
  for (const o of done) {
    const key = o.completed_at.slice(0, 7);
    groups[key] = (groups[key] || 0) + 1;
  }
  return {
    totals,
    done,
    months: Object.entries(groups).sort(),
    loss: loss.ranked,
  };
}
