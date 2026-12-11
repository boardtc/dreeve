"""Fail the build only on test failures that are not in known-test-differences.txt.

Usage: python3 check-test-results.py junit.xml known-test-differences.txt
"""
import sys
import xml.etree.ElementTree as ET

junit, known_file = sys.argv[1], sys.argv[2]
known = {
    line.strip()
    for line in open(known_file, encoding="utf-8")
    if line.strip() and not line.startswith("#")
}

failed = set()
for case in ET.parse(junit).iter("testcase"):
    if case.find("failure") is not None or case.find("error") is not None:
        failed.add(f"{case.get('class') or case.get('classname')}::{case.get('name')}")

new = sorted(failed - known)
fixed = sorted(known - failed)

print(f"{len(failed)} failing tests, {len(failed & known)} of them known differences.")
if fixed:
    print(f"\n{len(fixed)} known differences now pass (remove them from {known_file}):")
    print("\n".join(f"  {t}" for t in fixed))
if new:
    print(f"\n::error::{len(new)} unexpected test failures:")
    print("\n".join(f"  {t}" for t in new))
    sys.exit(1)
