import { describe, expect, it } from "vitest";
import { name } from "../src/index";

describe("wp-plugin workspace", () => {
  it("exports its name", () => {
    expect(name).toBe("wp-plugin");
  });
});
