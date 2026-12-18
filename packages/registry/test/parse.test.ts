import { readFileSync } from "node:fs";
import { describe, expect, it } from "vitest";
import {
  SourceFormatError,
  parseOperatorText,
  parsePlainCidr,
  parsePrefixesJson,
  parseRespect,
  parseUpstream,
  slugify,
} from "../src/parse.js";

const fixture = (name: string) => readFileSync(new URL(`./fixtures/${name}`, import.meta.url), "utf8");

describe("parsePrefixesJson", () => {
  it("reads creationTime and v4/v6 prefixes", () => {
    expect(parsePrefixesJson(fixture("gptbot.json"))).toEqual({
      creationTime: "2026-09-22T02:00:07.000000",
      cidrs: ["132.196.86.0/24", "74.7.244.0/25"],
    });
    expect(parsePrefixesJson(fixture("googlebot.json")).cidrs).toContain("2001:4860:4801:10::/64");
  });

  it("returns null creationTime when absent", () => {
    expect(parsePrefixesJson('{"prefixes":[{"ipv4Prefix":"1.2.3.0/24"}]}').creationTime).toBeNull();
  });

  it("throws SourceFormatError for an HTML error page", () => {
    expect(() => parsePrefixesJson(fixture("html-error.html"))).toThrow(SourceFormatError);
  });

  it("throws SourceFormatError when prefixes is missing", () => {
    expect(() => parsePrefixesJson('{"creationTime":"x"}')).toThrow(SourceFormatError);
  });

  it("throws SourceFormatError on an invalid CIDR", () => {
    expect(() => parsePrefixesJson('{"prefixes":[{"ipv4Prefix":"999.0.0.0/8"}]}')).toThrow(SourceFormatError);
  });

  it("throws SourceFormatError on a prefix entry with neither ipv4Prefix nor ipv6Prefix", () => {
    expect(() => parsePrefixesJson('{"prefixes":[{"foo":"1.2.3.0/24"}]}')).toThrow(SourceFormatError);
  });
});

describe("parsePlainCidr", () => {
  it("reads one CIDR per line, skipping blanks", () => {
    expect(parsePlainCidr(fixture("cloudflare-v4.txt"))).toEqual(["173.245.48.0/20", "103.21.244.0/22"]);
  });

  it("handles CRLF line endings", () => {
    expect(parsePlainCidr("2400:cb00::/32\r\n2606:4700::/32\r\n")).toEqual(["2400:cb00::/32", "2606:4700::/32"]);
  });

  it("throws SourceFormatError on an HTML body", () => {
    expect(() => parsePlainCidr(fixture("html-error.html"))).toThrow(SourceFormatError);
  });
});

describe("parseUpstream", () => {
  const bots = parseUpstream(fixture("robots.json"));

  it("skips meta keys starting with __", () => {
    expect(bots.map((b) => b.key)).not.toContain("__usage_ai-training");
    expect(bots).toHaveLength(6);
  });

  it("extracts operator text, respect and label", () => {
    expect(bots.find((b) => b.key === "ChatGPT-User")).toEqual({
      key: "ChatGPT-User",
      operatorText: "[OpenAI](https://openai.com)",
      respects: true,
      label: "AI Assistants",
    });
  });

  it("throws SourceFormatError when the body is not an object", () => {
    expect(() => parseUpstream("[]")).toThrow(SourceFormatError);
    expect(() => parseUpstream(fixture("html-error.html"))).toThrow(SourceFormatError);
  });
});

describe("parseOperatorText", () => {
  it("uses a markdown link label", () => {
    expect(parseOperatorText("[Anthropic](https://www.anthropic.com)")).toEqual({ id: "anthropic", name: "Anthropic" });
  });

  it("uses plain text", () => {
    expect(parseOperatorText("ByteDance")).toEqual({ id: "bytedance", name: "ByteDance" });
    expect(parseOperatorText("Meta/Facebook")).toEqual({ id: "meta", name: "Meta" });
  });

  it("maps empty or unclear operators to unknown", () => {
    expect(parseOperatorText("Unclear at this time.")).toEqual({ id: "unknown", name: "Unknown" });
    expect(parseOperatorText("  ")).toEqual({ id: "unknown", name: "Unknown" });
  });
});

describe("parseRespect", () => {
  it.each([
    ["Yes", true],
    ["[Yes](https://x)", true],
    ["No", false],
    ["[No](https://x)", false],
    ["Unclear at this time.", null],
    ["At the discretion of Diffbot users.", null],
  ])("%s → %s", (input, expected) => expect(parseRespect(input)).toBe(expected));
});

describe("slugify", () => {
  it.each([
    ["ChatGPT-User", "chatgpt-user"],
    ["AGI Agent", "agi-agent"],
    ["  Weird__Name!! ", "weird-name"],
    ["Claude-Web", "claude-web"],
  ])("%s → %s", (input, expected) => expect(slugify(input)).toBe(expected));
});

describe("vendor ranges with host bits set", () => {
  it("are published as their network address", () => {
    expect(parsePrefixesJson('{"prefixes":[{"ipv4Prefix":"1.2.3.4/24"},{"ipv6Prefix":"2001:DB8::1/32"}]}').cidrs).toEqual([
      "1.2.3.0/24",
      "2001:db8::/32",
    ]);
    expect(parsePlainCidr("10.1.2.3/8\r\n173.245.48.0/20\n")).toEqual(["10.0.0.0/8", "173.245.48.0/20"]);
  });
});
