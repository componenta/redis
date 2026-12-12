# Redis keyspace comparison

Run the same public `RedisKeyspace` workload against an exact previous source
revision and the current checkout. PHP 8.4+ and Python 3 are sufficient; no Redis
server or Composer packages are needed.

```bash
python3 benchmarks/compare-keyspace.py --php php > keyspace-comparison.json
```

The default baseline is `577091c30c50b5a1132c646fa4b2a2818e5d78e7`. It must be
available in local Git history. Select another known revision with `--baseline`.
No refs are fetched or changed. The previous source is loaded from a temporary
file in its own PHP process; no old implementation is shipped in this package.

The default comparison uses seven alternating before/after pairs. Each process
warms up with 10,000 calls and records seven samples of 300,000 operations for
each scenario. It reports the median of paired ratios and their range, as well
as raw timings and PHP/OPcache/JIT settings. Use `--pairs`, `--samples` and
`--iterations` for smaller diagnostic runs.

`*_reused` keeps one immutable keyspace and creates a key each time.
`*_constructed` includes construction and one call. Timing includes consumption
of the result length; exact expected key bytes are checked before the timed
loop. Benchmark checks are not a replacement for the public contract suite.

The retained-allocation sample holds 10,000 objects alive, outside the timed
loop. It includes the array of references and PHP object-store allocation.
Compare the before/after delta for the same scenario; the absolute number is
not the isolated object size. The derived-prefix optimization retains one
additional string per keyspace, proportional to its prefix and tag lengths.

Use the same runtime and a quiet machine for both revisions. Shared-runner CPU
noise can affect these tiny operations substantially. These measurements do
not measure Redis requests, network latency or complete consumer throughput,
and they impose no timing threshold on tests or CI.
