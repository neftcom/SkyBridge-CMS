#!/usr/bin/env python3
"""Reproduce the storage design comparison on temporary synthetic SQLite databases."""
import json
import math
import random
import sqlite3
import statistics
import tempfile
import threading
import time
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path


def connection(path):
    db = sqlite3.connect(path)
    db.execute("PRAGMA foreign_keys=ON")
    db.execute("PRAGMA journal_mode=WAL")
    db.execute("PRAGMA synchronous=FULL")
    return db


def measure(operation, count):
    samples = []
    for i in range(count):
        start = time.perf_counter_ns()
        operation(i)
        samples.append((time.perf_counter_ns() - start) / 1e6)
    samples.sort()
    return [round(statistics.median(samples), 3), round(samples[math.ceil(0.95 * count) - 1], 3)]


def sample_row(i, place, rng):
    return (i, place, int(rng.random() < 0.8), rng.randrange(100_000), f"Material {i}",
            rng.randrange(4), rng.randrange(10_000))


def create_storage(db, model, places):
    columns = "id INTEGER PRIMARY KEY, place INTEGER, live INTEGER, stamp INTEGER, title TEXT"
    if model == "per_place":
        for place in range(places):
            table = f"p{place}"
            db.execute(f"CREATE TABLE {table}({columns}, category INTEGER, price INTEGER)")
            db.execute(f"CREATE INDEX feed_{table} ON {table}(live,stamp DESC,id DESC)")
            db.execute(f"CREATE INDEX filter_{table} ON {table}(live,category,price,id)")
        return
    db.execute(f"CREATE TABLE entry({columns})")
    db.execute("CREATE INDEX feed_place ON entry(place,live,stamp DESC,id DESC)")
    db.execute("CREATE INDEX feed_all ON entry(live,stamp DESC,id DESC)")
    db.execute("""CREATE TABLE field(id INTEGER REFERENCES entry, key TEXT, value INTEGER,
                PRIMARY KEY(id,key)) WITHOUT ROWID""")
    db.execute("CREATE INDEX field_values ON field(key,value,id)")
    if model == "projection":
        db.execute("""CREATE TABLE filters(id INTEGER PRIMARY KEY REFERENCES entry,
                    place INTEGER, live INTEGER, category INTEGER, price INTEGER)""")
        db.execute("CREATE INDEX filter_place ON filters(place,live,category,price,id)")


def insert_rows(db, model, rows):
    if model == "per_place":
        for row in rows:
            db.execute(f"INSERT INTO p{row[1]} VALUES(?,?,?,?,?,?,?)", row)
        return
    db.executemany("INSERT INTO entry VALUES(?,?,?,?,?)", (r[:5] for r in rows))
    db.executemany("INSERT INTO field VALUES(?,?,?)",
                   ((r[0], k, r[j]) for r in rows for k, j in (("category", 5), ("price", 6))))
    if model == "projection":
        db.executemany("INSERT INTO filters VALUES(?,?,?,?,?)",
                       ((r[0], r[1], r[2], r[5], r[6]) for r in rows))


def queries(model, places, place):
    latest = "ORDER BY stamp DESC,id DESC LIMIT 20"
    criteria = "live=1 AND category=2 AND price BETWEEN 1000 AND 7999 ORDER BY price,id LIMIT 20"
    if model == "per_place":
        union = " UNION ALL ".join(f"SELECT id,stamp FROM p{n} WHERE live=1" for n in range(places))
        return (f"SELECT id FROM p{place} WHERE live=1 {latest}",
                f"SELECT id FROM p{place} WHERE {criteria}",
                f"{union} {latest}")
    if model == "projection":
        filtered = f"SELECT id FROM filters WHERE place={place} AND {criteria}"
    else:
        filtered = f"""SELECT e.id,(SELECT value FROM field WHERE id=e.id AND key='price') AS price
            FROM entry e WHERE e.place={place} AND e.live=1
            AND (SELECT value FROM field WHERE id=e.id AND key='category')=2
            AND price BETWEEN 1000 AND 7999 ORDER BY price,e.id LIMIT 20"""
    return (f"SELECT id FROM entry WHERE place={place} AND live=1 {latest}", filtered,
            f"SELECT id,stamp FROM entry WHERE live=1 {latest}")


def bench_storage(path, model, places, rows, additions, expected):
    db = connection(path)
    try:
        with db:
            create_storage(db, model, places)
            insert_rows(db, model, rows)
        db.execute("ANALYZE")
        indices = list(range(0, places, max(1, places // 10)))
        statements = [queries(model, places, i) for i in indices]
        for i, statements_for_place in zip(indices, statements):
            for j, statement in enumerate(statements_for_place):
                result = [r[0] for r in db.execute(statement)]
                assert result == expected[i][j], (model, i, j)
        result = {}
        for j, metric in enumerate(("section", "fields", "global_feed")):
            result[metric] = measure(lambda i: db.execute(statements[i % len(statements)][j]).fetchall(), 101)

        def append(i):
            with db:
                insert_rows(db, model, additions[i])

        result["commit_20"] = measure(append, len(additions))
        assert db.execute("PRAGMA quick_check").fetchone() == ("ok",)
        assert not db.execute("PRAGMA foreign_key_check").fetchall()
        if model == "projection":
            assert db.execute("""SELECT count(*) FROM filters f JOIN entry e USING(id)
                JOIN field c ON c.id=e.id AND c.key='category' JOIN field p ON p.id=e.id AND p.key='price'
                WHERE f.place=e.place AND f.live=e.live AND f.category=c.value AND f.price=p.value"""
                              ).fetchone()[0] == len(rows) + sum(map(len, additions))
        db.execute("PRAGMA wal_checkpoint(TRUNCATE)")
        result["bytes"] = path.stat().st_size
        return result
    finally:
        db.close()


def tree_test(path, closure):
    db = connection(path)
    children = """WITH RECURSIVE tree(id) AS (SELECT ? UNION ALL
        SELECT e.id FROM place e JOIN tree ON e.parent=tree.id) SELECT id FROM tree ORDER BY id"""
    stored = "SELECT d FROM reach WHERE a=? ORDER BY d"
    with db:
        db.execute("CREATE TABLE place(id INTEGER PRIMARY KEY,parent INTEGER REFERENCES place)")
        db.execute("CREATE INDEX siblings ON place(parent,id)")
        db.executemany("INSERT INTO place VALUES(?,?)",
                       ((i, (i - 2) // 5 + 1 if i > 1 else None) for i in range(1, 19532)))
        if closure:
            db.execute("""CREATE TABLE reach(a INTEGER REFERENCES place,d INTEGER REFERENCES place,
                        PRIMARY KEY(a,d)) WITHOUT ROWID""")
            db.execute("CREATE INDEX ancestors ON reach(d,a)")
            db.execute("""WITH RECURSIVE ancestors(a,d) AS (SELECT id,id FROM place UNION ALL
                SELECT p.parent,d FROM place p JOIN ancestors ON p.id=a WHERE p.parent IS NOT NULL)
                INSERT INTO reach SELECT a,d FROM ancestors""")
    db.execute("ANALYZE")
    read = stored if closure else children
    expected = db.execute(children, (2,)).fetchall()
    assert len(expected) == 3906 and db.execute(read, (2,)).fetchall() == expected

    def move(i):
        new_parent = 12 if i % 2 == 0 else 1
        # Both bindings are predetermined; include the cycle check in both timed transactions.
        with db:
            if closure:
                assert not db.execute("SELECT 1 FROM reach WHERE a=2 AND d=?", (new_parent,)).fetchone()
                db.execute("""DELETE FROM reach WHERE a IN (SELECT a FROM reach WHERE d=2 AND a<>2)
                    AND d IN (SELECT d FROM reach WHERE a=2)""")
                db.execute("""INSERT INTO reach SELECT parents.a,kids.d FROM reach parents CROSS JOIN reach kids
                    WHERE parents.d=? AND kids.a=2""", (new_parent,))
            else:
                assert not db.execute("""WITH RECURSIVE up(id) AS (SELECT ? UNION ALL SELECT parent
                    FROM place JOIN up ON place.id=up.id WHERE parent IS NOT NULL)
                    SELECT 1 FROM up WHERE id=2""", (new_parent,)).fetchone()
            db.execute("UPDATE place SET parent=? WHERE id=2", (new_parent,))

    result = {"subtree": measure(lambda _: db.execute(read, (2,)).fetchall(), 101),
              "move": measure(move, 31)}
    for node in (1, 2, 3, 12):
        assert db.execute(read, (node,)).fetchall() == db.execute(children, (node,)).fetchall()
    assert not db.execute("PRAGMA foreign_key_check").fetchall()
    db.execute("PRAGMA wal_checkpoint(TRUNCATE)")
    result["bytes"] = path.stat().st_size
    db.close()
    return result


def writers_test(path, writers):
    # Hold the main connection for the whole run so all workers use the same WAL.
    main_db = connection(path)
    with main_db:
        main_db.execute("CREATE TABLE message(id INTEGER PRIMARY KEY, topic INTEGER, body TEXT)")
        main_db.execute("CREATE INDEX recent ON message(topic,id DESC)")
    barrier = threading.Barrier(writers)
    batches = 160
    records = 20

    def writer(worker):
        db = sqlite3.connect(path, timeout=5)
        db.execute("PRAGMA synchronous=FULL")
        wait_times = []
        barrier.wait()
        try:
            for batch in range(worker, batches, writers):
                start = time.perf_counter_ns()
                with db:
                    db.execute("BEGIN IMMEDIATE")
                    wait_times.append((time.perf_counter_ns() - start) / 1e6)
                    db.executemany("INSERT INTO message VALUES(?,?,?)",
                                   ((batch * records + j, j % 4, "post") for j in range(records)))
            return wait_times
        finally:
            db.close()

    start = time.perf_counter()
    with ThreadPoolExecutor(max_workers=writers) as pool:
        waits = sorted(t for group in pool.map(writer, range(writers)) for t in group)
    elapsed = time.perf_counter() - start
    assert main_db.execute("SELECT COUNT(*) FROM message").fetchone()[0] == batches * records
    assert main_db.execute("PRAGMA integrity_check").fetchone() == ("ok",)
    main_db.close()
    return {"transactions_per_second": round(batches / elapsed),
            "wait_p95_ms": round(waits[math.ceil(0.95 * len(waits)) - 1], 3),
            "wait_max_ms": round(waits[-1], 3)}


def main():
    report = {"sqlite": sqlite3.sqlite_version}
    with tempfile.TemporaryDirectory() as temp:
        directory = Path(temp)
        for places, per_place in ((25, 400), (250, 400)):
            rng = random.Random(218)
            rows = [sample_row(i, i % places, rng) for i in range(places * per_place)]
            additions = [[sample_row(len(rows) + i * 20 + j, rng.randrange(places), rng)
                          for j in range(20)] for i in range(41)]
            live = sorted((r for r in rows if r[2]), key=lambda r: (r[3], r[0]), reverse=True)
            global_ids = [r[0] for r in live[:20]]
            expected = {}
            for place in range(0, places, max(1, places // 10)):
                section = [r for r in live if r[1] == place]
                matched = sorted((r for r in section if r[5] == 2 and 1000 <= r[6] <= 7999),
                                 key=lambda r: (r[6], r[0]))
                expected[place] = ([r[0] for r in section[:20]], [r[0] for r in matched[:20]], global_ids)
            report[len(rows)] = {
                model: bench_storage(directory / f"{places}-{model}", model, places, rows, additions, expected)
                for model in ("shared_fields", "per_place", "projection")}
        report["tree"] = {name: tree_test(directory / name, closure)
                          for name, closure in (("parent", False), ("closure", True))}
        report["writers"] = {n: writers_test(directory / f"writers-{n}", n) for n in (1, 4)}
    print(json.dumps(report, indent=2))


if __name__ == "__main__":
    main()
