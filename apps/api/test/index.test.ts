import { describe, expect, it } from "vitest";
import { name } from "../src/index";

describe("api workspace", () => {
  it("exports its name", () => {
    expect(name).toBe("api");
  });
});
