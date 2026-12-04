"""
Bluesky → the newsroom. Listens to the public Jetstream (every new post, ~40/s), keeps English and
Spanish posts, and every minute writes /out/trends.json:
  - hashtags and shared links, counted as DISTINCT AUTHORS per hour (so one spammer counts once),
    compared with their average hour over the last 24 h (ratio = how unusual it is);
  - posts that mention the reader's topics of interest (/out/topics.json, written by the engine).
Nothing is stored beyond 25 hours of counts and the last 200 topic posts. Social media = attention, not facts.
"""
import asyncio, collections, hashlib, json, os, re, time, unicodedata, urllib.parse
import websockets

OUT = "/out"
HOSTS = ["jetstream2.us-east.bsky.network", "jetstream1.us-east.bsky.network", "jetstream1.us-west.bsky.network", "jetstream2.us-west.bsky.network"]
LANGS = {"en", "es"}
BUCKET = 600                      # 10-minute buckets
KEEP = 25 * 3600 // BUCKET        # 25 hours of buckets

def norm(s):
    s = unicodedata.normalize("NFD", s.lower())
    return "".join(c for c in s if unicodedata.category(c) != "Mn")

def clean_url(u):
    try:
        p = urllib.parse.urlsplit(u.strip())
        q = [(k, v) for k, v in urllib.parse.parse_qsl(p.query) if not k.lower().startswith(("utm_", "fbclid", "gclid", "ref", "s"))]
        return urllib.parse.urlunsplit((p.scheme, p.netloc.lower().removeprefix("www."), p.path.rstrip("/"), urllib.parse.urlencode(q), ""))
    except Exception:
        return u

class Bucket:
    def __init__(self):
        self.seen = set()                     # hashes of (author, thing): distinct authors only
        self.tags = collections.Counter()
        self.links = collections.Counter()
        self.posts = 0
        self.langs = collections.Counter()

    def add(self, did, kind, key):
        h = hash((did, kind, key))
        if h in self.seen:
            return
        self.seen.add(h)
        (self.tags if kind == "t" else self.links)[key] += 1

    def close(self):                          # finished bucket: keep only the counts that matter
        self.seen = set()
        self.tags = collections.Counter(dict(self.tags.most_common(3000)))
        self.links = collections.Counter(dict(self.links.most_common(3000)))

buckets = collections.OrderedDict()           # bucket start → Bucket
titles = {}                                   # url → title (from link cards)
topic_posts = collections.deque(maxlen=200)
topics, topic_re, topics_mtime = [], None, 0
stats = {"connected_to": None, "since": None, "errors": 0}
cursor = None

def load_topics():
    global topics, topic_re, topics_mtime
    path = os.path.join(OUT, "topics.json")
    try:
        m = os.path.getmtime(path)
        if m != topics_mtime:
            topics = [t for t in json.load(open(path)) if t.strip()]
            topic_re = re.compile(r"(?<![\w])(" + "|".join(re.escape(norm(t)) for t in sorted(topics, key=len, reverse=True)) + r")(?![\w])") if topics else None
            topics_mtime = m
    except Exception:
        pass

def bucket_for(ts):
    start = int(ts) // BUCKET * BUCKET
    if start not in buckets:
        for b in buckets.values():
            b.close() if b.seen else None
        buckets[start] = Bucket()
        while len(buckets) > KEEP:
            buckets.popitem(last=False)
    return buckets[start]

def handle(m):
    global cursor
    cursor = m.get("time_us", cursor)
    c = m.get("commit") or {}
    if c.get("operation") != "create" or c.get("collection") != "app.bsky.feed.post":
        return
    r = c.get("record") or {}
    langs = set(r.get("langs") or [])
    if not langs & LANGS:
        return
    did = m.get("did", "")
    b = bucket_for(time.time())
    b.posts += 1
    for l in langs & LANGS:
        b.langs[l] += 1
    text = r.get("text") or ""
    for f in r.get("facets") or []:
        for ft in f.get("features") or []:
            t = ft.get("$type", "")
            if t.endswith("#tag") and ft.get("tag"):
                b.add(did, "t", ft["tag"].lower()[:60])
            elif t.endswith("#link") and ft.get("uri", "").startswith("http"):
                b.add(did, "l", clean_url(ft["uri"]))
    ext = (r.get("embed") or {}).get("external") or ((r.get("embed") or {}).get("media") or {}).get("external")
    if ext and ext.get("uri", "").startswith("http"):
        u = clean_url(ext["uri"])
        b.add(did, "l", u)
        if ext.get("title"):
            titles[u] = ext["title"][:300]
            if len(titles) > 50000:
                for k in list(titles)[:10000]:
                    titles.pop(k, None)
    if topic_re:
        found = sorted({mm.group(1) for mm in topic_re.finditer(norm(text))})
        if found:
            topic_posts.appendleft({"text": text[:500], "topics": found, "lang": sorted(langs & LANGS)[0],
                                    "at": r.get("createdAt"), "url": f"https://bsky.app/profile/{did}/post/{c.get('rkey')}"})

def summary():
    now = time.time()
    starts = list(buckets)
    recent = [buckets[s] for s in starts if s > now - 3600]                       # last hour
    base = [buckets[s] for s in starts if now - 25 * 3600 < s <= now - 3600]      # the 24 h before
    hours = max(1, len(base) * BUCKET / 3600)
    def table(attr, n, min_authors):
        last = collections.Counter()
        for b in recent:
            last.update(getattr(b, attr))
        prev = collections.Counter()
        for b in base:
            prev.update(getattr(b, attr))
        rows = []
        for k, v in last.most_common(400):
            if v < min_authors:
                break
            avg = prev[k] / hours
            rows.append({"key": k, "authors_1h": v, "avg_hour": round(avg, 1), "ratio": round(v / avg, 1) if avg >= 0.5 else None})
        top = rows[:n]
        rising = sorted([r for r in rows if r["ratio"] is None or r["ratio"] >= 3], key=lambda r: -(r["ratio"] or 99) * r["authors_1h"])[:n]
        return top, rising
    tags_top, tags_rising = table("tags", 30, 5)
    links_top, links_rising = table("links", 30, 5)
    for rows in (links_top, links_rising):
        for r in rows:
            r["title"] = titles.get(r["key"])
            r["domain"] = urllib.parse.urlsplit(r["key"]).netloc
    tc = collections.Counter()
    for p in topic_posts:
        if p["at"] and p["at"] >= time.strftime("%Y-%m-%dT%H:%M", time.gmtime(now - 3600)):
            tc.update(p["topics"])
    return {"updated": int(now), "baseline_hours": round(hours, 1), "posts_last_hour": sum(b.posts for b in recent),
            "langs_last_hour": dict(sum((b.langs for b in recent), collections.Counter())),
            "hashtags": tags_top, "hashtags_rising": tags_rising, "links": links_top, "links_rising": links_rising,
            "topic_counts_1h": dict(tc.most_common()), "topic_posts": list(topic_posts)[:60], "listener": stats}

async def writer():
    while True:
        await asyncio.sleep(60)
        load_topics()
        try:
            tmp = os.path.join(OUT, ".trends.json")
            json.dump(summary(), open(tmp, "w"), ensure_ascii=False)
            os.replace(tmp, os.path.join(OUT, "trends.json"))
        except Exception as e:
            print("write failed:", e)

async def listen():
    i = 0
    while True:
        host = HOSTS[i % len(HOSTS)]
        url = f"wss://{host}/subscribe?wantedCollections=app.bsky.feed.post" + (f"&cursor={cursor - 5_000_000}" if cursor else "")
        try:
            async with websockets.connect(url, max_size=2**21, ping_interval=30) as ws:
                stats.update(connected_to=host, since=int(time.time()))
                print("connected to", host, flush=True)
                async for raw in ws:
                    try:
                        handle(json.loads(raw))
                    except Exception:
                        stats["errors"] += 1
        except Exception as e:
            print("disconnected:", e, flush=True)
            stats["connected_to"] = None
            i += 1
            await asyncio.sleep(5)

async def nostr_trending():
    """Every 30 min: the 24 h trending Nostr notes from Primal's public cache (readable text, author names) -> /out/nostr.json."""
    while True:
        try:
            async with websockets.connect("wss://cache2.primal.net/v1", max_size=2**23, open_timeout=20) as ws:
                await ws.send(json.dumps(["REQ", "trending", {"cache": ["explore_global_trending_24h"]}]))
                notes, names = [], {}
                while True:
                    m = json.loads(await asyncio.wait_for(ws.recv(), 30))
                    if m[0] == "EOSE":
                        break
                    if m[0] == "EVENT":
                        e = m[2]
                        if e.get("kind") == 1:
                            notes.append(e)
                        elif e.get("kind") == 0:
                            try:
                                c = json.loads(e["content"])
                                names[e["pubkey"]] = c.get("display_name") or c.get("name")
                            except Exception:
                                pass
            out = [{"id": n["id"], "author": names.get(n["pubkey"]) or n["pubkey"][:10], "text": n["content"][:1000],
                    "at": n.get("created_at"), "url": "https://njump.me/" + n["id"]} for n in notes]
            tmp = os.path.join(OUT, ".nostr.json")
            json.dump({"updated": int(time.time()), "source": "Primal trending 24h", "notes": out}, open(tmp, "w"), ensure_ascii=False)
            os.replace(tmp, os.path.join(OUT, "nostr.json"))
            print("nostr: wrote", len(out), "notes", flush=True)
        except Exception as e:
            print("nostr failed:", e, flush=True)
        await asyncio.sleep(1800)


async def main():
    load_topics()
    await asyncio.gather(listen(), writer(), nostr_trending())

asyncio.run(main())
