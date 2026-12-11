import { describe, expect, it } from "vitest";
import { isValidCidr } from "../src/cidr.js";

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
