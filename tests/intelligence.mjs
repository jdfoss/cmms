import assert from "node:assert/strict";
import { metrics } from "../resources/js/intelligence.js";
const from = "2026-01-01",
  end = "2026-01-02";
const t = {
  assets: [{ id: 1 }, { id: 2 }],
  orders: [
    {
      id: 1,
      asset_id: 1,
      kind: "Reactive",
      hours: "3",
      completed_at: from + "T10:00Z",
    },
    { id: 2, asset_id: 2, plan_id: 1, due: from },
  ],
  downtime: [1, 2].map((h) => ({
    asset_id: 1,
    started: from + "T0" + h + ":00Z",
    ended: from + "T04:00Z",
    classification: "Unplanned",
  })),
};
const report = (id) =>
  Object.fromEntries(metrics(t, from, from, id, Date.parse(end)).totals);
assert.equal(report(1).Availability, "87.5%");
assert.equal(report(1)["MTBF estimate"], "21.00 h");
assert.equal(report(1)["Average reactive labour"], "3.00 h");
assert.equal(report(2)["PPM on time"], "0.0%");
assert.equal(report(2)["MTBF estimate"], "—");
assert.equal(metrics(t, end, from, null), null);
console.log("Reporting windows, coverage, overlap and estimates passed");
