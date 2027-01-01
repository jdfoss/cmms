// Turn spreadsheet files into import rows. Kept free of Vue for testing.
export const DATES = ["commissioned", "warranty_until"];
export const AMOUNTS = ["purchase_cost", "replacement_cost"];

/** Decode a CSV. Excel often saves Windows-1252 instead of UTF-8. */
export function decode(bytes) {
  const data = new Uint8Array(bytes);
  if (data[0] === 0xff && data[1] === 0xfe)
    return new TextDecoder("utf-16le").decode(data);
  if (data[0] === 0xfe && data[1] === 0xff)
    return new TextDecoder("utf-16be").decode(data);
  try {
    return new TextDecoder("utf-8", { fatal: true }).decode(data);
  } catch {
    return new TextDecoder("windows-1252").decode(data);
  }
}

const SPLIT = /^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})(?:\s+[\d:]+)?$/;

/**
 * Work out whether written dates start with the day or the month. Returns
 * "dmy" or "mdy" when a date proves it, "ask" when either fits and "" when
 * there is nothing to decide. Contradictory files are reported by toDate.
 */
export function dateOrder(rows) {
  let found = "";
  for (const row of rows)
    for (const key of DATES) {
      const parts = SPLIT.exec(row[key] || "");
      if (!parts) continue;
      if (Number(parts[1]) > 12) return "dmy";
      if (Number(parts[2]) > 12) return "mdy";
      found = "ask";
    }
  return found;
}

/** Convert to YYYY-MM-DD. Text that is not a real date is left unchanged. */
export function toDate(value, order) {
  const parts = SPLIT.exec(value);
  if (!parts) return value;
  const [day, month] =
    order === "mdy" ? [parts[2], parts[1]] : [parts[1], parts[2]];
  const result =
    parts[3] + "-" + month.padStart(2, "0") + "-" + day.padStart(2, "0");
  const real = new Date(result + "T00:00:00Z");
  return !isNaN(real) && real.toISOString().slice(0, 10) === result
    ? result
    : value;
}

/** Remove currency signs and thousands separators. */
export function toAmount(value) {
  const text = value.replace(/^[A-Z]{3}\s*|[\s\u00a0£$€]|\s*[A-Z]{3}$/g, "");
  if (/^\d{1,3}(,\d{3})+(\.\d+)?$/.test(text)) return text.replaceAll(",", "");
  if (/^\d{1,3}(\.\d{3})+,\d{1,2}$|^\d{1,3}(\.\d{3}){2,}$/.test(text))
    return text.replaceAll(".", "").replace(",", ".");
  if (/^\d+,\d{1,2}$/.test(text)) return text.replace(",", ".");
  return /^\d+(\.\d+)?$/.test(text) ? text : value;
}

export function normalise(row, order) {
  const result = { ...row };
  for (const key of DATES)
    if (result[key]) result[key] = toDate(result[key], order);
  for (const key of AMOUNTS)
    if (result[key]) result[key] = toAmount(result[key]);
  return result;
}
