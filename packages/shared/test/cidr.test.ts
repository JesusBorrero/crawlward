import { describe, expect, it } from "vitest";
import { isCanonicalCidr, isValidCidr, normalizeCidr } from "../src/cidr.js";

describe("isValidCidr", () => {
  it.each(["20.15.240.64/28", "0.0.0.0/0", "10.0.0.1/32", "2001:db8::/32", "::/0", "2a06:98c0::/29"])(
    "accepts %s",
    (cidr) => expect(isValidCidr(cidr)).toBe(true),
  );

  it.each([
    "2001:db8::/129",
    "999.1.1.1/8",
    "10.0.0.0/33",
    "10.0.0.0",
    "abc",
    "10.0.0.0/",
    "10.0.0.0/-1",
    "1.2.3/24",
    "2001:db8:::1/64",
    " 10.0.0.0/8",
  ])("rejects %s", (cidr) => expect(isValidCidr(cidr)).toBe(false));
});

describe("host bits", () => {
  it.each(["10.0.0.0/8", "10.0.0.1/32", "0.0.0.0/0", "2001:db8::/32", "2001:DB8::/32", "::1/128", "20.15.240.64/28"])(
    "%s has no host bits set",
    (cidr) => expect(isCanonicalCidr(cidr)).toBe(true),
  );

  it.each(["10.0.0.1/8", "20.15.240.65/28", "2001:db8::1/32", "1.2.3.4/0", "not-a-cidr"])(
    "%s is not canonical",
    (cidr) => expect(isCanonicalCidr(cidr)).toBe(false),
  );

  it.each([
    ["10.1.2.3/8", "10.0.0.0/8"],
    ["20.15.240.65/28", "20.15.240.64/28"],
    ["2001:db8::1/32", "2001:db8::/32"],
    ["2001:DB8:0:0:0:0:0:0/32", "2001:db8::/32"],
    ["10.0.0.0/8", "10.0.0.0/8"],
  ])("normalizes %s to %s", (cidr, expected) => expect(normalizeCidr(cidr)).toBe(expected));
});
