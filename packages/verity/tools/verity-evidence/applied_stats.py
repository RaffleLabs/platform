"""Statistics and charts for the applied Verity evidence.

    python applied_stats.py <csv dir> <evidence out dir>

Reads the CSVs written by `vendor/bin/testbench verity:evidence` (scripts/verity-evidence.sh,
stage applied), runs the goodness-of-fit tests below, and writes
  <out>/applied/results.json   every test with its statistic and p-value
  <out>/applied/results.md     the same as a table (pulled into SUMMARY.md)
  <out>/applied/*.png          charts

Tests (all two-sided where that makes sense; H0 = the code does what the spec says):
  single     winner index uniform on 0..N-1: chi-square (exact bins for N <= 2140,
             else 1000 bins with exact expected counts), randomised KS
             ((index + U) / N is Uniform(0,1) exactly under H0; U from a fixed
             numpy seed), binomial tests on index 0 and index N-1;
             VERITY-2 discards per pick: geometric with keep probability N / 2^m.
  multi      no repeats; every position uniform; each pair of positions jointly
             uniform over distinct pairs (binned, exact expected counts); the
             redraw sequence: winner p is uniform over the N - p + 1 entries not
             yet drawn (rank among the remaining); N = 7, k = 3: all 210 ordered
             triples equally likely.
  instant    per tier: each ticket equally likely to hold the tier's prizes;
             any prize per ticket; full table (shape b): tier x ticket table;
             clustering: the number of runs (prize / no prize along tickets
             1..max) against its exact distribution (Wald-Wolfowitz).
  allocation every unsold number equally likely; sets scenarios: every set of
             q unsold numbers equally likely; sold numbers never picked.
"""
import csv
import glob
import itertools
import json
import math
import os
import sys

import matplotlib

matplotlib.use("Agg")
import matplotlib.pyplot as plt  # noqa: E402
import numpy as np  # noqa: E402
from scipy import stats  # noqa: E402
from scipy.special import gammaln  # noqa: E402

BLUE, ORANGE, INK, INK2, MUTED, SURFACE = "#2a78d6", "#eb6834", "#0b0b0b", "#52514e", "#898781", "#fcfcfb"
RNG = np.random.default_rng(20261106)  # fixed: the KS jitter is reproducible
RESULTS = []


def style():
    plt.rcParams.update({
        "figure.facecolor": SURFACE, "axes.facecolor": SURFACE, "savefig.facecolor": SURFACE,
        "axes.edgecolor": MUTED, "axes.labelcolor": INK2, "xtick.color": MUTED, "ytick.color": MUTED,
        "text.color": INK, "axes.grid": True, "grid.color": "#e6e5e1", "grid.linewidth": 0.6,
        "axes.spines.top": False, "axes.spines.right": False, "font.size": 9, "axes.titlesize": 10,
        "lines.linewidth": 2,
    })


def add(group, case, test, stat, p, n=None, note=""):
    RESULTS.append({"group": group, "case": case, "test": test, "statistic": None if stat is None else float(stat),
                    "p": None if p is None else float(p), "samples": n, "note": note})


def chisq(obs, exp, ddof=0, scale=1.0):
    """Pearson chi-square. scale corrects for draws without replacement: when each
    sample puts q distinct items into m cells, the statistic is multiplied by
    (m - 1) / (m - q) so it is again asymptotically chi-square(m - 1)."""
    obs = np.asarray(obs, dtype=float)
    exp = np.asarray(exp, dtype=float)
    # Pool cells with expected < 5 (in order) so the chi-square approximation holds.
    if (exp < 5).any():
        o2, e2, ao, ae = [], [], 0.0, 0.0
        for o, e in zip(obs, exp):
            ao += o
            ae += e
            if ae >= 5:
                o2.append(ao); e2.append(ae); ao = ae = 0.0
        if ae > 0:
            if e2:
                o2[-1] += ao; e2[-1] += ae
            else:
                o2.append(ao); e2.append(ae)
        obs, exp = np.array(o2), np.array(e2)
    stat = float(((obs - exp) ** 2 / exp).sum()) * scale
    df = len(obs) - 1 - ddof
    return stat, float(stats.chi2.sf(stat, df)), df


def uniform_index_tests(group, case, idx, n, label="index"):
    d = len(idx)
    if n == 1:
        ok = bool((idx == 0).all())
        add(group, case, f"{label}: always 0 (N = 1, no randomness used)", None, None, d, "PASS" if ok else "FAIL")
        return None
    if n <= 2140:
        obs = np.bincount(idx, minlength=n)
        exp = np.full(n, d / n)
        bins = n
    else:
        bins = 1000
        b = (idx.astype(np.int64) * bins) // n
        obs = np.bincount(b, minlength=bins)
        width = np.bincount((np.arange(n, dtype=np.int64) * bins) // n, minlength=bins)
        exp = d * width / n
    stat, p, df = chisq(obs, exp)
    add(group, case, f"{label}: chi-square ({bins} bins, df {df})", stat, p, d)
    u = (idx + RNG.random(d)) / n
    ks = stats.kstest(u, "uniform")
    add(group, case, f"{label}: KS, randomised", ks.statistic, ks.pvalue, d)
    for which, v in (("first", 0), ("last", n - 1)):
        c = int((idx == v).sum())
        add(group, case, f"{label}: {which} index ({v}) binomial, {c} hits vs {d / n:.1f} expected", None,
            stats.binomtest(c, d, 1 / n).pvalue, d)
    return obs, exp


def read_rows(path):
    with open(path, newline="") as f:
        rows = [r for r in csv.reader(f) if r and not r[0].startswith("#")]
    return rows[0], rows[1:]


def header_lines(path):
    """Leading '#' lines plus the CSV header line."""
    n = 0
    with open(path, newline="") as f:
        while f.readline().startswith("#"):
            n += 1
    return n + 1


def first_row(path):
    with open(path, newline="") as f:
        lines = [f.readline() for _ in range(header_lines(path) + 1)]
    return next(csv.reader([lines[-1]]))


def load(path, cols):
    return np.loadtxt(path, delimiter=",", skiprows=header_lines(path), usecols=cols, dtype=np.int64, ndmin=2)


def analyse_single(path, charts):
    spec = first_row(path)[0]
    a = load(path, (1, 4, 5))
    by_n = {int(n): a[a[:, 0] == n] for n in np.unique(a[:, 0])}
    for n, v in by_n.items():
        idx, disc = v[:, 1], v[:, 2]
        case = f"{spec} N={n:,}"
        res = uniform_index_tests("Main draw: single winner", case, idx, n)
        if res is not None:
            charts.append((spec, n, res[0], res[1]))
        if spec == "VERITY-2" and n > 1 and n & (n - 1) == 0:
            add("Main draw: single winner", case, "Simple Discard: N is a power of two, so nothing is ever discarded", None, None,
                len(disc), "PASS" if (disc == 0).all() else "FAIL")
        elif spec == "VERITY-2" and n > 1:
            m = (n - 1).bit_length()
            keep = n / 2 ** m
            top = 4
            obs = np.bincount(np.minimum(disc, top), minlength=top + 1)
            exp = np.array([keep * (1 - keep) ** j for j in range(top)] + [(1 - keep) ** top]) * len(disc)
            stat, p, df = chisq(obs, exp)
            add("Main draw: single winner", case, f"Simple Discard: discards per pick geometric (keep prob. {keep:.4f})", stat, p, len(disc))


def analyse_multi(path):
    row = first_row(path)
    spec, n, k = row[0], int(row[1]), int(row[2])
    w = load(path, tuple(range(4, 4 + k)))
    d = len(w)
    case = f"{spec} N={n:,} k={k}"
    g = "Main draw: several winners and redraws"
    repeats = int(sum(len(set(r)) != k for r in w.tolist()))
    add(g, case, "no entry drawn twice in a draw", None, None, d, "PASS" if repeats == 0 else f"FAIL ({repeats} draws)")
    for p in range(k):
        uniform_index_tests(g, case, w[:, p], n, label=f"winner {p + 1} marginal")
    # Redraw sequence: winner p's rank among the entries not yet drawn.
    for p in range(1, k):
        prev = np.sort(w[:, :p], axis=1)
        rank = w[:, p] - (prev < w[:, p:p + 1]).sum(axis=1)
        m = n - p
        if m <= 2140:
            stat, pv, df = chisq(np.bincount(rank, minlength=m), np.full(m, d / m))
        else:
            bins = 1000
            b = (rank * bins) // m
            width = np.bincount((np.arange(m) * bins) // m, minlength=bins)
            stat, pv, df = chisq(np.bincount(b, minlength=bins), d * width / m)
        add(g, case, f"redraw {p}: uniform over the {m:,} entries not yet drawn (df {df})", stat, pv, d)
    # Pairs of positions: binned joint distribution against exact expected counts.
    bins = min(n, 20)
    edges = (np.arange(n) * bins) // n
    size = np.bincount(edges, minlength=bins).astype(float)
    exp = (np.outer(size, size) - np.diag(size)) * d / (n * (n - 1))
    for a, b in itertools.combinations(range(k), 2):
        obs = np.zeros((bins, bins))
        np.add.at(obs, (edges[w[:, a]], edges[w[:, b]]), 1)
        mask = exp > 0
        stat, pv, df = chisq(obs[mask], exp[mask])
        add(g, case, f"winners {a + 1} and {b + 1} jointly uniform over distinct pairs ({bins}x{bins} bins)", stat, pv, d)
    if n == 7 and k == 3:
        code = (w[:, 0] * 7 + w[:, 1]) * 7 + w[:, 2]
        cells = [(x * 7 + y) * 7 + z for x, y, z in itertools.permutations(range(7), 3)]
        cnt = np.bincount(code, minlength=343)
        stat, pv, df = chisq(cnt[cells], np.full(len(cells), d / len(cells)))
        add(g, case, f"all {len(cells)} ordered winner triples equally likely", stat, pv, d)


def runs_pmf(n1, n0):
    """Exact distribution of the number of runs in a random arrangement of n1 ones and n0 zeros."""
    def lc(a, b):
        return gammaln(a + 1) - gammaln(b + 1) - gammaln(a - b + 1) if 0 <= b <= a else -np.inf
    total = lc(n1 + n0, n1)
    pmf = {}
    for r in range(2, 2 * min(n1, n0) + 2):
        if r % 2 == 0:
            j = r // 2
            v = math.log(2) + lc(n1 - 1, j - 1) + lc(n0 - 1, j - 1)
        else:
            j = (r - 1) // 2
            v = np.logaddexp(lc(n1 - 1, j) + lc(n0 - 1, j - 1), lc(n1 - 1, j - 1) + lc(n0 - 1, j))
        if np.isfinite(v):
            pmf[r] = math.exp(v - total)
    return pmf


def analyse_instant(path, shapes, charts):
    row = first_row(path)
    spec, shape = row[0], row[1]
    sh = shapes[shape]
    mx = sh["max"]
    t = load(path, tuple(range(3, len(row)))) - 1  # 0-based ticket
    tables = len(t)
    g = "Instant-win tables"
    case = f"{spec} shape {shape} ({mx} tickets, {t.shape[1]} prizes)"
    start = 0
    tier_counts = []
    for p in sh["prizes"]:
        q = p["quantity"]
        obs = np.bincount(t[:, start:start + q].ravel(), minlength=mx)
        stat, pv, df = chisq(obs, np.full(mx, tables * q / mx), scale=(mx - 1) / (mx - q))
        add(g, case, f"tier {p['prize']} (x{q}): every ticket equally likely (df {df})", stat, pv, tables)
        tier_counts.append((p["prize"], obs / (tables * q / mx)))
        start += q
    charts.append((spec, shape, tier_counts))
    s = t.shape[1]
    if s < mx:
        obs = np.bincount(t.ravel(), minlength=mx)
        stat, pv, df = chisq(obs, np.full(mx, tables * s / mx), scale=(mx - 1) / (mx - s))
        add(g, case, f"any prize: every ticket equally likely (df {df})", stat, pv, tables)
        has = np.zeros((tables, mx), dtype=np.int8)
        has[np.arange(tables)[:, None], t] = 1
        runs = 1 + (np.diff(has, axis=1) != 0).sum(axis=1)
        pmf = runs_pmf(s, mx - s)
        rs = sorted(pmf)
        cnt = np.array([(runs == r).sum() for r in rs])
        stat, pv, df = chisq(cnt, np.array([pmf[r] for r in rs]) * tables)
        mean_exp = 1 + 2 * s * (mx - s) / mx
        add(g, case, f"clustering: runs of prize/no prize vs exact distribution (mean {runs.mean():.2f}, expected {mean_exp:.2f})", stat, pv, tables)
        charts.append(("runs", spec, shape, rs, cnt / tables, [pmf[r] for r in rs]))
    else:
        tier_of_slot = np.concatenate([[i] * p["quantity"] for i, p in enumerate(sh["prizes"])])
        obs = np.zeros((len(sh["prizes"]), mx))
        np.add.at(obs, (np.broadcast_to(tier_of_slot, t.shape), t), 1)
        exp = np.array([[tables * p["quantity"] / mx] * mx for p in sh["prizes"]])
        stat, pv, df = chisq(obs.ravel(), exp.ravel(), ddof=len(sh["prizes"]) + mx - 2, scale=(mx - 1) / mx)
        add(g, case, f"full table: tier x ticket contingency (df {df})", stat, pv, tables)


def analyse_allocation(path, charts):
    with open(path, newline="") as f:
        meta = f.readline().split()
    scen, mx = meta[2], int(meta[4])
    sold = set(int(x) for x in meta[6:])
    picks = load(path, tuple(range(2, len(first_row(path)))))
    p_count, q = picks.shape
    g = "Ticket allocation (CheckoutService::pickNumbers)"
    case = f"{scen}: {mx} numbers, {len(sold)} sold, {q} per purchase"
    bad = int(np.isin(picks, list(sold)).sum()) if sold else 0
    add(g, case, "sold numbers never picked", None, None, p_count, "PASS" if bad == 0 else f"FAIL ({bad})")
    free = np.array(sorted(set(range(1, mx + 1)) - sold))
    obs = np.bincount(picks.ravel(), minlength=mx + 1)[free]
    stat, pv, df = chisq(obs, np.full(len(free), p_count * q / len(free)), scale=(len(free) - 1) / (len(free) - q))
    add(g, case, f"every unsold number equally likely (df {df})", stat, pv, p_count)
    charts.append((scen, free, obs / (p_count * q / len(free))))
    if scen.startswith("sets"):
        pos = {v: i for i, v in enumerate(free)}
        code = np.zeros(p_count, dtype=np.int64)
        for j in range(q):
            code = code * len(free) + np.vectorize(pos.get)(picks[:, j])
        combos = list(itertools.combinations(range(len(free)), q))
        keys = np.array([sum(c[j] * len(free) ** (q - 1 - j) for j in range(q)) for c in combos])
        uniq, cnt = np.unique(code, return_counts=True)
        lookup = dict(zip(uniq.tolist(), cnt.tolist()))
        obs = np.array([lookup.get(k, 0) for k in keys.tolist()])
        stray = p_count - obs.sum()
        stat, pv, df = chisq(obs, np.full(len(combos), p_count / len(combos)))
        add(g, case, f"every set of {q} unsold numbers equally likely ({len(combos):,} sets, df {df})", stat, pv, p_count,
            "" if stray == 0 else f"{stray} unsorted rows")


def chart_single(charts, out):
    charts = [c for c in charts if c[1] > 1]
    for spec in sorted(set(c[0] for c in charts)):
        cs = sorted((c for c in charts if c[0] == spec), key=lambda c: c[1])
        cols = 3
        rows = math.ceil(len(cs) / cols)
        fig, axes = plt.subplots(rows, cols, figsize=(11, 2.6 * rows), squeeze=False)
        for ax, (_, n, obs, exp) in zip(axes.ravel(), cs):
            ratio = obs / exp
            x = np.arange(len(obs))
            sd = 1 / np.sqrt(exp)
            ax.fill_between(x, 1 - 3 * sd, 1 + 3 * sd, color="#e6e5e1", step="mid", linewidth=0, label="±3σ under H0")
            if len(obs) <= 40:
                ax.plot(x, ratio, color=BLUE, linewidth=0, marker="o", markersize=7, label="observed / expected")
                ax.set_xticks(x)
            else:
                ax.plot(x, ratio, color=BLUE, linewidth=0.8, label="observed / expected")
            ax.axhline(1, color=INK2, linewidth=1)
            ax.set_title(f"N = {n:,}" + ("" if len(obs) == n else f" ({len(obs)} bins)"))
            ax.set_xlabel("winner index" if len(obs) == n else "index bin")
        for ax in axes.ravel()[len(cs):]:
            ax.axis("off")
        axes[0, 0].legend(frameon=False, loc="lower left", fontsize=8)
        fig.suptitle(f"{spec} single-winner draws: winner index frequency relative to uniform", color=INK)
        fig.tight_layout()
        fig.savefig(os.path.join(out, f"single-index-{spec.lower()}.png"), dpi=130)
        plt.close(fig)


def chart_instant(charts, out):
    for c in charts:
        if c[0] == "runs":
            _, spec, shape, rs, obs, exp = c
            fig, ax = plt.subplots(figsize=(7, 3))
            keep = [i for i, e in enumerate(exp) if e > 1e-5]
            rs = [rs[i] for i in keep]
            ax.bar(rs, [obs[i] for i in keep], color=BLUE, width=0.7, label="observed")
            ax.plot(rs, [exp[i] for i in keep], color=ORANGE, linewidth=0, marker="o", markersize=4,
                    label="exact distribution under H0")
            ax.text(0.01, 0.97, "odd counts are likelier: a table usually starts and ends without a prize",
                    transform=ax.transAxes, va="top", fontsize=8, color=INK2)
            ax.set_xlabel("number of runs (prize / no prize) along the tickets")
            ax.set_ylabel("share of tables")
            ax.set_title(f"{spec} instant tables, shape {shape}: clustering (runs test)")
            ax.legend(frameon=False, loc="center left")
            fig.tight_layout()
            fig.savefig(os.path.join(out, f"instant-runs-{spec.lower()}-{shape}.png"), dpi=130)
            plt.close(fig)
        else:
            spec, shape, tiers = c
            fig, axes = plt.subplots(len(tiers), 1, figsize=(10, 1.5 * len(tiers) + 0.6), sharex=True, squeeze=False)
            for ax, (name, ratio) in zip(axes[:, 0], tiers):
                ax.plot(np.arange(1, len(ratio) + 1), ratio, color=BLUE, linewidth=0.8)
                ax.axhline(1, color=INK2, linewidth=1)
                ax.set_ylabel(name, rotation=0, labelpad=14)
            axes[-1, 0].set_xlabel("ticket number")
            fig.suptitle(f"{spec} instant tables, shape {shape}: prize frequency per ticket relative to uniform", color=INK)
            fig.tight_layout()
            fig.savefig(os.path.join(out, f"instant-tiers-{spec.lower()}-{shape}.png"), dpi=130)
            plt.close(fig)


def chart_allocation(charts, out):
    fig, axes = plt.subplots(len(charts), 1, figsize=(10, 1.8 * len(charts) + 0.6), squeeze=False)
    for ax, (scen, free, ratio) in zip(axes[:, 0], charts):
        # Dots, not a line: sold numbers are gaps, and a line would bridge them.
        ax.plot(free, ratio, color=BLUE, linewidth=0, marker="o", markersize=5 if len(free) < 50 else 2)
        ax.axhline(1, color=INK2, linewidth=1)
        ax.set_title(scen, loc="left")
    axes[-1, 0].set_xlabel("unsold ticket number")
    fig.suptitle("pickNumbers: how often each unsold number was picked, relative to uniform", color=INK)
    fig.tight_layout()
    fig.savefig(os.path.join(out, "allocation-frequency.png"), dpi=130)
    plt.close(fig)


def chart_pvalues(out):
    ps = np.array([r["p"] for r in RESULTS if r["p"] is not None])
    fig, ax = plt.subplots(figsize=(7, 3))
    ax.hist(ps, bins=20, range=(0, 1), color=BLUE, rwidth=0.9, label="applied tests")
    ax.axhline(len(ps) / 20, color=ORANGE, linewidth=2, label="expected if every H0 holds")
    ax.set_xlabel("p-value")
    ax.set_ylabel("tests")
    ax.set_title(f"All {len(ps)} applied p-values (should look flat)")
    ax.legend(frameon=False)
    fig.tight_layout()
    fig.savefig(os.path.join(out, "pvalues.png"), dpi=130)
    plt.close(fig)
    return ps


def verdict(r):
    if r["p"] is None:
        return r["note"]
    if r["p"] < 1e-6:
        return "FAIL"
    if r["p"] < 0.001:
        return "low (rerun)"
    return "pass"


def main():
    src, out_root = sys.argv[1], sys.argv[2]
    out = os.path.join(out_root, "applied")
    os.makedirs(out, exist_ok=True)
    style()
    shapes = json.load(open(os.path.join(src, "instant-shapes.json")))
    single, inst, alloc = [], [], []
    for p in sorted(glob.glob(os.path.join(src, "single-*.csv"))):
        analyse_single(p, single)
    for p in sorted(glob.glob(os.path.join(src, "multi-*.csv"))):
        analyse_multi(p)
    for p in sorted(glob.glob(os.path.join(src, "instant-*.csv"))):
        analyse_instant(p, shapes, inst)
    for p in sorted(glob.glob(os.path.join(src, "allocation-*.csv"))):
        analyse_allocation(p, alloc)
    chart_single(single, out)
    chart_instant(inst, out)
    if alloc:
        chart_allocation(alloc, out)
    ps = chart_pvalues(out)

    second = stats.kstest(ps, "uniform")
    summary = {
        "tests_with_p": int(len(ps)),
        "below_0.01": int((ps < 0.01).sum()), "expected_below_0.01": round(len(ps) * 0.01, 1),
        "below_0.001": int((ps < 0.001).sum()), "expected_below_0.001": round(len(ps) * 0.001, 2),
        "min_p": float(ps.min()),
        "second_level_ks_p": float(second.pvalue),
        "exact_checks_failed": int(sum(1 for r in RESULTS if r["p"] is None and not str(r["note"]).startswith("PASS"))),
    }
    json.dump({"summary": summary, "results": RESULTS}, open(os.path.join(out, "results.json"), "w"), indent=1)

    lines = ["| Group | Case | Test | Samples | Statistic | p-value | Verdict |", "|---|---|---|---:|---:|---:|---|"]
    for r in RESULTS:
        st = "" if r["statistic"] is None else f"{r['statistic']:.4g}"
        pv = "" if r["p"] is None else f"{r['p']:.4f}"
        lines.append(f"| {r['group']} | {r['case']} | {r['test']} | {r['samples'] or ''} | {st} | {pv} | {verdict(r)} |")
    open(os.path.join(out, "results.md"), "w", encoding="utf-8", newline="\n").write("\n".join(lines) + "\n")
    print(json.dumps(summary, indent=1))


if __name__ == "__main__":
    main()
