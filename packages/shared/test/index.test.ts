import { describe, expect, it } from "vitest";
import { name } from "../src/index";

describe("shared workspace", () => {
  it("exports its name", () => {
    expect(name).toBe("shared");
  });
});
