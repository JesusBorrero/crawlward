/** Validation for IPv4/IPv6 CIDR strings. Pure (no Node APIs) so it runs in Workers and browsers. */

function isIPv4(addr: string): boolean {
  const parts = addr.split(".");
  if (parts.length !== 4) return false;
  return parts.every((p) => /^(0|[1-9]\d{0,2})$/.test(p) && Number(p) <= 255);
}

function isIPv6(addr: string): boolean {
  if (!/^[0-9a-fA-F:]+$/.test(addr)) return false;
  const halves = addr.split("::");
  if (halves.length > 2) return false;
  const groups = (s: string) => (s === "" ? [] : s.split(":"));
  const head = groups(halves[0] ?? "");
  const tail = halves.length === 2 ? groups(halves[1] ?? "") : [];
  const all = [...head, ...tail];
  if (!all.every((g) => /^[0-9a-fA-F]{1,4}$/.test(g))) return false;
  return halves.length === 2 ? all.length <= 7 : all.length === 8;
}

/** True for `a.b.c.d/n` (n 0–32) or `ipv6/n` (n 0–128). No surrounding whitespace allowed. */
export function isValidCidr(value: string): boolean {
  const slash = value.indexOf("/");
  if (slash < 0 || slash !== value.lastIndexOf("/")) return false;
  const addr = value.slice(0, slash);
  const bits = value.slice(slash + 1);
  if (!/^(0|[1-9]\d{0,2})$/.test(bits)) return false;
  const n = Number(bits);
  if (isIPv4(addr)) return n <= 32;
  if (isIPv6(addr)) return n <= 128;
  return false;
}

/** Address as a number and its width in bits, or null. */
function toBits(addr: string): { value: bigint; width: number } | null {
  if (isIPv4(addr)) return { value: addr.split(".").reduce((v, p) => (v << 8n) | BigInt(p), 0n), width: 32 };
  if (!isIPv6(addr)) return null;
  const [head = "", tail] = addr.split("::");
  const groups = (s: string) => (s === "" ? [] : s.split(":"));
  const h = groups(head);
  const t = tail === undefined ? [] : groups(tail);
  const all = [...h, ...Array<string>(8 - h.length - t.length).fill("0"), ...t];
  return { value: all.reduce((v, g) => (v << 16n) | BigInt(parseInt(g, 16)), 0n), width: 128 };
}

function split(value: string): { bits: { value: bigint; width: number }; prefix: number } | null {
  if (!isValidCidr(value)) return null;
  const [addr = "", prefix = ""] = value.split("/");
  const bits = toBits(addr);
  return bits ? { bits, prefix: Number(prefix) } : null;
}

function hostMask(width: number, prefix: number): bigint {
  return (1n << BigInt(width - prefix)) - 1n;
}

/** True for a valid CIDR whose host bits are all zero (`10.0.0.0/8`, not `10.0.0.1/8`). */
export function isCanonicalCidr(value: string): boolean {
  const parsed = split(value);
  return parsed !== null && (parsed.bits.value & hostMask(parsed.bits.width, parsed.prefix)) === 0n;
}

/** IPv6 in RFC 5952 form: lower case, longest run of two or more zero groups shortened to "::". */
function formatIPv6(value: bigint): string {
  const groups = Array.from({ length: 8 }, (_, i) => Number((value >> BigInt(112 - 16 * i)) & 0xffffn));
  let best = -1;
  let bestLen = 1;
  for (let i = 0; i < 8; ) {
    if (groups[i] !== 0) {
      i++;
      continue;
    }
    let j = i;
    while (j < 8 && groups[j] === 0) j++;
    if (j - i > bestLen) [best, bestLen] = [i, j - i];
    i = j;
  }
  const hex = groups.map((g) => g.toString(16));
  if (best < 0) return hex.join(":");
  return `${hex.slice(0, best).join(":")}::${hex.slice(best + bestLen).join(":")}`;
}

/** The CIDR with host bits cleared, addresses in canonical form (`10.1.2.3/8` → `10.0.0.0/8`). Throws on an invalid CIDR. */
export function normalizeCidr(value: string): string {
  const parsed = split(value);
  if (parsed === null) throw new Error(`invalid CIDR "${value}"`);
  const { bits, prefix } = parsed;
  const net = bits.value & ~hostMask(bits.width, prefix);
  const addr =
    bits.width === 32
      ? [24n, 16n, 8n, 0n].map((s) => String((net >> s) & 0xffn)).join(".")
      : formatIPv6(net);
  return `${addr}/${prefix}`;
}
