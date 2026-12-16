import { expect, it } from "vitest";
import { Fragment, jsx, jsxs } from "../src/jsx-runtime.js";

it("makes the elements JSX asks for", () => {
  const one = jsx("a", { href: "#", children: "x" }, "k");
  expect([one.type, one.key, one.props]).toEqual(["a", "k", { href: "#", children: "x" }]);
  expect(jsxs(Fragment, { children: ["a", "b"] }).props.children).toEqual(["a", "b"]);
});
