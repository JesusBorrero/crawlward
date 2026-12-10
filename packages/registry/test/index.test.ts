import { describe, expect, it } from "vitest";
import { name } from "../src/index";

describe("registry workspace", () => {
  it("exports its name", () => {
    expect(name).toBe("registry");
  });
});
