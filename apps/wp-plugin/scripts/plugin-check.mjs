// The release step's reading of Plugin Check (scripts/wp.mjs release).

/** Plugin Check's findings from `--format=json` output: one JSON list per file, after a "FILE: …" line. */
export function pluginCheckFindings(out) {
  const findings = [];
  let file = "";
  for (const line of out.split(/\r?\n/)) {
    if (line.startsWith("FILE: ")) file = line.slice(6).trim();
    else if (line.trim().startsWith("[")) for (const f of JSON.parse(line)) findings.push({ file, ...f });
  }
  return findings;
}

/**
 * What stops a release: a run that did not finish, any error, and warnings beyond those accepted in
 * scripts/plugin-check-accepted.json (each entry names a code, a file, how many and why).
 */
export function pluginCheckProblems({ code, findings, accepted }) {
  if (code !== 0) return [`Plugin Check stopped with code ${code}`];
  const problems = findings.filter((f) => f.type === "ERROR").map((f) => `ERROR ${f.code} ${f.file}:${f.line ?? ""} ${f.message}`);
  const counts = new Map();
  for (const f of findings.filter((f) => f.type !== "ERROR")) {
    const key = `${f.code} in ${f.file}`;
    counts.set(key, (counts.get(key) ?? 0) + 1);
  }
  for (const [key, count] of counts) {
    const allowed = accepted.find((a) => `${a.code} in ${a.file}` === key)?.count ?? 0;
    if (count > allowed) problems.push(`${count} × ${key}, ${allowed} accepted`);
  }
  return problems;
}
