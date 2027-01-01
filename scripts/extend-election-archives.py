"""Extend dated publisher listing URLs through the supplied inclusive day."""
import argparse
import json
from datetime import date, timedelta
from pathlib import Path

manifest = Path(__file__).resolve().parents[1] / "projects/election-issues-2027.json"
dated_outlets = {"politics-nigeria", "voice-of-nigeria", "naija-news", "icir", "the-whistler", "news-central"}
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("through", type=date.fromisoformat)
args = parser.parse_args()
project = json.loads(manifest.read_text())
start = date.fromisoformat(project["starts_on"])
if args.through < start:
    parser.error("End date precedes project start")
for source in project["sources"]:
    if source["slug"] in dated_outlets:
        urls = dict.fromkeys(source.get("archive_urls", []))
        for offset in range((args.through - start).days + 1):
            day = start + timedelta(days=offset)
            urls[f"{source['url']}/{day:%Y/%m/%d}/"] = None
        if len(urls) > 1000:
            parser.error("Source exceeds the supported archive URL limit")
        source["archive_urls"] = list(urls)
manifest.write_text(json.dumps(project, ensure_ascii=False, indent=4) + "\n")
