import { describe, expect, it } from "vitest";
import { dockerUserArgs } from "../../scripts/php.mjs";

describe("dockerUserArgs", () => {
  it("adds nothing on Windows, where Docker Desktop maps file owners itself", () => {
    expect(dockerUserArgs("win32", () => 1000, () => 1000)).toEqual([]);
  });

  it("runs as the current user elsewhere, so vendor/ and caches are not owned by root", () => {
    expect(dockerUserArgs("linux", () => 1001, () => 1002)).toEqual(["--user", "1001:1002"]);
    expect(dockerUserArgs("darwin", () => 501, () => 20)).toEqual(["--user", "501:20"]);
  });

  it("adds nothing when the user id is unknown", () => {
    expect(dockerUserArgs("linux", undefined, undefined)).toEqual([]);
  });
});
