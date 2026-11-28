"""python -m verity_ref verify <verification.json | dir> [--audit chain.json] [--no-bls] [--strict-beacon]
python -m verity_ref vectors <test-vectors.json>
python -m verity_ref cavp <cavp-hmac-drbg-sha256.json>
python -m verity_ref fetch --api https://host.example [--prefix verity] --out <dir> <ref> [<ref> …]
"""

import argparse
import json
import os
import sys
import urllib.request

from . import drand, vectors
from .verify import is_record, verify_chain, verify_record


def _load(path):
    with open(path, encoding="utf-8") as f:
        return json.load(f)


def _events_of(doc):
    """Events from a full-chain export (a list, or {"events": [...]}) or a /verity/audit response."""
    if isinstance(doc, list):
        return doc, None
    if "data" in doc:
        doc = doc["data"]
    return doc.get("events", []), doc.get("chain")


def _chain_note(events, server_chain):
    seqs = sorted(e["seq"] for e in events)
    if seqs and seqs[0] == 1 and seqs[-1] == len(seqs):
        ok, detail = verify_chain(events)
        return ("PASS" if ok else "FAIL", "whole audit chain re-hashed and linked", detail)
    if server_chain:
        return ("WARN" if server_chain.get("valid") else "FAIL", "audit chain",
                f"partial events only; the server reports valid={server_chain.get('valid')} over "
                f"{server_chain.get('checked')} events (not re-checked here)")
    return ("SKIP", "audit chain", "partial events only and no chain verdict")


def cmd_verify(args) -> int:
    paths = []
    if os.path.isdir(args.path):
        for name in sorted(os.listdir(args.path)):
            p = os.path.join(args.path, name)
            if name.endswith(".json") and not name.endswith(".audit.json") and os.path.isfile(p):
                paths.append(p)
    else:
        paths = [args.path]
    shared = None
    if args.audit:
        events, server_chain = _events_of(_load(args.audit))
        shared = (events, _chain_note(events, server_chain))
    if not args.no_bls and not drand.bls_available():
        print("note: py_ecc is not installed, so drand BLS signatures are SKIPPED (see README)")
    failed = verified = pending = scheduled = 0
    # Every record given, by ref: a VERITY-3 draw's carried entries are checked against the draws they came from.
    others = {}
    for p in paths:
        try:
            doc = _load(p)
            if is_record(doc):
                others[(doc.get("data", doc).get("competition") or {}).get("ref")] = doc
        except (OSError, ValueError):
            pass
    for p in paths:
        try:
            doc = _load(p)
        except (OSError, ValueError) as e:
            print(f"== {p}: unreadable ({e})")
            failed += 1
            continue
        if not is_record(doc):
            if not os.path.isdir(args.path):
                print(f"== {p}: not a verification record")
                failed += 1
            continue
        events, note = (shared if shared else (None, None))
        side = p[:-5] + ".audit.json"
        if not shared and os.path.exists(side):
            events, server_chain = _events_of(_load(side))
            note = _chain_note(events, server_chain)
        rep = verify_record(doc, events, note, bls=not args.no_bls, strict_beacon=args.strict_beacon, others=others)
        rep.print()
        if rep.failed:
            failed += 1
        elif rep.pending:
            pending += 1
        elif rep.scheduled:
            scheduled += 1
        else:
            verified += 1
    print(f"\n{verified} verified, {failed} failed, {pending} not drawn (void or pending)"
          + (f", {scheduled} verified with a redraw scheduled (SCHEDULED: neither passed nor failed)" if scheduled else ""))
    return 1 if failed or not (verified or scheduled) else 0


def cmd_vectors(args) -> int:
    _, failed = vectors.run_file(args.path, out=(lambda s: None if s.startswith("ok") and args.quiet else print(s)))
    return 1 if failed else 0


def cmd_cavp(args) -> int:
    cases = _load(args.path)["cases"]
    ok = sum(vectors.cavp_case(c) for c in cases)
    print(f"CAVP HMAC_DRBG SHA-256: {ok}/{len(cases)} match")
    return 0 if ok == len(cases) else 1


def _get(url):
    req = urllib.request.Request(url, headers={"Accept": "application/json"})
    with urllib.request.urlopen(req, timeout=30) as r:
        return r.read()


def cmd_fetch(args) -> int:
    os.makedirs(args.out, exist_ok=True)
    base = args.api.rstrip("/")
    for slug in args.slugs:
        # The record carries its own audit events (`audit`); the package's routes (VERITY_ROUTES=true).
        with open(os.path.join(args.out, f"{slug}.json"), "wb") as f:
            f.write(_get(f"{base}/{args.prefix.strip('/')}/competitions/{slug}/verification"))
        print("fetched", slug)
    return 0


def main(argv=None) -> int:
    ap = argparse.ArgumentParser(prog="python -m verity_ref", description="Clean-room Verity reference verifier")
    sub = ap.add_subparsers(dest="cmd", required=True)
    v = sub.add_parser("verify", help="run the section 7 procedure on verification records")
    v.add_argument("path")
    v.add_argument("--audit", help="audit events: a full-chain export or a /verity/audit response")
    v.add_argument("--no-bls", action="store_true", help="skip the drand BLS pairing check")
    v.add_argument("--strict-beacon", action="store_true", help="fail (not warn) on a non-drand beacon")
    v.set_defaults(fn=cmd_verify)
    t = sub.add_parser("vectors", help="run docs/verity/test-vectors.json")
    t.add_argument("path")
    t.add_argument("-q", "--quiet", action="store_true")
    t.set_defaults(fn=cmd_vectors)
    c = sub.add_parser("cavp", help="run the NIST CAVP HMAC_DRBG vectors")
    c.add_argument("path")
    c.set_defaults(fn=cmd_cavp)
    f = sub.add_parser("fetch", help="download verification records and their audit events")
    f.add_argument("--api", required=True)
    f.add_argument("--prefix", default="verity", help="the package\'s route prefix (VERITY_ROUTE_PREFIX)")
    f.add_argument("--out", required=True)
    f.add_argument("slugs", nargs="+")
    f.set_defaults(fn=cmd_fetch)
    args = ap.parse_args(argv)
    return args.fn(args)


if __name__ == "__main__":
    sys.exit(main())
