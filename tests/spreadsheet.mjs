import assert from "node:assert/strict";
import {
  dateOrder,
  decode,
  normalise,
  toAmount,
  toDate,
} from "../resources/js/spreadsheet.js";
const bytes = (...x) => new Uint8Array(x).buffer;
assert.equal(decode(bytes(0x43, 0x61, 0x66, 0xe9)), "Café");
assert.equal(decode(bytes(0x43, 0x61, 0x66, 0xc3, 0xa9)), "Café");
assert.equal(decode(bytes(0xff, 0xfe, 0x41, 0, 0xe9, 0)), "Aé");
const written = (...days) => days.map((commissioned) => ({ commissioned }));
assert.equal(dateOrder(written("01/02/2024", "25/02/2024")), "dmy");
assert.equal(dateOrder(written("01/02/2024", "02/25/2024")), "mdy");
assert.equal(dateOrder(written("01/02/2024", "")), "ask");
assert.equal(dateOrder(written("2024-02-01")), "");
assert.equal(toDate("1/2/2024", "dmy"), "2024-02-01");
assert.equal(toDate("1/2/2024", "mdy"), "2024-01-02");
assert.equal(toDate("01.02.2024 00:00", "dmy"), "2024-02-01");
assert.equal(toDate("31/02/2024", "dmy"), "31/02/2024");
assert.equal(toDate("2024-02-01", "dmy"), "2024-02-01");
for (const [raw, clean] of [
  ["1,250.00", "1250.00"],
  ["£1,250", "1250"],
  ["GBP 10.5", "10.5"],
  ["1.250,50 €", "1250.50"],
  ["12,5", "12.5"],
  ["1,234,567.89", "1234567.89"],
  ["10.505", "10.505"],
  ["about 10", "about 10"],
  ["-5", "-5"],
])
  assert.equal(toAmount(raw), clean, raw);
assert.deepEqual(
  normalise({ name: "1/2/2024", commissioned: "", purchase_cost: "$9" }, "dmy"),
  { name: "1/2/2024", commissioned: "", purchase_cost: "9" },
);
console.log("Spreadsheet text, dates and amounts passed");
