// Half-open UTC intervals. Combine overlaps within one asset only.
export function analyse(records, from = -Infinity, to = Infinity) {
  const assets = new Map();
  let raw = 0,
    count = 0,
    loss = 0;
  for (const r of records) {
    const start = Math.max(from, Date.parse(r.started)),
      end = Math.min(
        to,
        r.ended ? Math.min(Date.now(), Date.parse(r.ended)) : Date.now(),
      );
    if (!(start < end)) continue;
    if (!assets.has(r.asset_id)) assets.set(r.asset_id, []);
    assets.get(r.asset_id).push([start, end]);
    raw += end - start;
    count++;
  }
  const ranked = [];
  for (const [id, events] of assets) {
    let last = -Infinity,
      ms = 0,
      stops = 0;
    for (const [a, b] of events.sort((x, y) => x[0] - y[0])) {
      if (a > last) stops++;
      ms += Math.max(0, b - Math.max(last, a));
      last = Math.max(last, b);
    }
    loss += ms;
    ranked.push({ id, hours: ms / 36e5, stops });
  }
  return {
    hours: loss / 36e5,
    count,
    overlap: (raw - loss) / 36e5,
    ranked: ranked.sort((a, b) => b.hours - a.hours),
  };
}
