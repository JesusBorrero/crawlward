import { readFileSync } from "node:fs";
import { describe, expect, it } from "vitest";
import { pluginCheckFindings, pluginCheckProblems } from "../../scripts/plugin-check.mjs";

const csv = { file: "includes/Data/Csv.php", type: "WARNING", code: "PluginCheck.Security.DirectDB.UnescapedDBParameter", line: 143, message: "x" };
const accepted = [{ code: csv.code, file: csv.file, count: 1, reason: "keyset query" }];

describe("the Plugin Check gate of the release step", () => {
  it("reads findings from its JSON output", () => {
    const out = `FILE: includes/Data/Csv.php\n[{"line":143,"column":1,"type":"WARNING","code":"${csv.code}","message":"x"}]\n`;
    expect(pluginCheckFindings(out)).toEqual([{ file: csv.file, line: 143, column: 1, type: "WARNING", code: csv.code, message: "x" }]);
  });

  it("passes the accepted findings of a clean run", () => {
    expect(pluginCheckProblems({ code: 0, findings: [csv], accepted })).toEqual([]);
  });

  it("fails a run that crashed, even after printing accepted findings", () => {
    expect(pluginCheckProblems({ code: 255, findings: [csv], accepted })).toEqual(["Plugin Check stopped with code 255"]);
  });

  it("fails a new finding of an accepted kind in the same file", () => {
    expect(pluginCheckProblems({ code: 0, findings: [csv, { ...csv, line: 200 }], accepted })).toEqual([
      `2 × ${csv.code} in ${csv.file}, 1 accepted`,
    ]);
  });

  it("fails any error and any finding nobody accepted", () => {
    const error = { ...csv, type: "ERROR", code: "WordPress.Security.EscapeOutput.OutputNotEscaped" };
    const other = { ...csv, file: "includes/Plugin.php" };
    expect(pluginCheckProblems({ code: 0, findings: [error, other], accepted: [] })).toEqual([
      `ERROR ${error.code} ${error.file}:143 x`,
      `1 × ${other.code} in ${other.file}, 0 accepted`,
    ]);
  });

  it("every accepted finding gives its reason and how many there are", () => {
    const list = JSON.parse(readFileSync(new URL("../../scripts/plugin-check-accepted.json", import.meta.url), "utf8"));
    for (const entry of list) {
      expect(entry.reason.length).toBeGreaterThan(20);
      expect(Number.isInteger(entry.count) && entry.count > 0).toBe(true);
    }
  });
});
