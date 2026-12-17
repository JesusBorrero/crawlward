import { describe, expect, it } from "vitest";
import { weekOf } from "../src/week.js";

describe("weekOf", () => {
  it("gives the Monday (UTC) of the day", () => {
    expect(weekOf(Date.UTC(2026, 11, 17, 12))).toBe("2026-12-14");
  });

  it("counts Sunday night as the week that began the Monday before", () => {
    expect(weekOf(Date.UTC(2026, 11, 20, 23, 59, 59))).toBe("2026-12-14");
  });

  it("starts a new week at Monday midnight", () => {
    expect(weekOf(Date.UTC(2026, 11, 21, 0, 0, 0))).toBe("2026-12-21");
  });
});
