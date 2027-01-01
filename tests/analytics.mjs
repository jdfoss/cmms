import { analyse } from "../resources/js/downtime.js";
import { firstGap, rosterGrid } from "../resources/js/planning.js";
import assert from "node:assert/strict";
const records = [
  [1, 0, 5],
  [1, 1, 2],
  [1, 4, 6],
  [1, 8, 10],
  [2, 4, 6],
].map(([asset_id, a, b]) => ({
  asset_id,
  started: new Date(a * 36e5).toISOString(),
  ended: new Date(b * 36e5).toISOString(),
}));
const result = analyse(records, 36e5, 9 * 36e5);
assert.equal(result.hours, 8);
assert.equal(result.overlap, 2);
assert.equal(result.ranked[0].stops, 2);
const day = "2030-01-07";
const data = {
  people: [{ id: 1 }, { id: 2 }],
  shifts: [],
  external: [{ worker: 2, planned_day: day, start_minute: 510, duration: 90 }],
};
const orders = [
  { id: 6, assignee: 1, planned_day: day, start_minute: 660, duration: 60 },
];
const rows = rosterGrid(data, orders, [{ order_id: 6, user_id: 2 }], [day]);
assert.deepEqual(
  rows.map((r) => r.booked),
  [60, 150],
);
assert.equal(
  firstGap(
    rows.map((r) => r.cells[0]),
    60,
  ),
  600,
);
assert.equal(
  firstGap(
    rows.map((r) => r.cells[0]),
    90,
  ),
  720,
);
assert.equal(
  firstGap(
    rows.map((r) => r.cells[0]),
    300,
  ),
  null,
);
assert.equal(
  firstGap(
    rows.map((r) => r.cells[0]),
    60,
    631,
  ),
  720,
);
console.log("Availability, slot ranking inputs and downtime checks passed");
