"""Price data web search: search + fetch + parse retailer pages (decision #215).

Learned from the old price_finder.py (DuckDuckGo via ddgs, httpx, BeautifulSoup), rebuilt
to return *candidate offers* only — Laravel asks the selected LLM provider to pick the
listings that are the same product, then runs its own validator (trusted retailer, cited,
currency rate, IQR outliers) and storage.

Polite by design: one honest User-Agent, robots.txt honoured per host (cached), a small
concurrency limit with one request at a time per host, short timeouts, a byte cap per
page, no retries, category / search pages skipped. Structured data first (JSON-LD
Product/Offer, Open Graph product:price, microdata itemprop=price), the search snippet
only as a fallback.
"""

from __future__ import annotations

import asyncio
import json
import logging
import re
from dataclasses import asdict, dataclass, field
from urllib.parse import urlparse
from urllib.robotparser import RobotFileParser

import httpx
from bs4 import BeautifulSoup

from .config import settings

logger = logging.getLogger(__name__)

# ddgs regions per selling country (wt-wt = no region).
REGIONS = {
    "SA": "xa-en", "AE": "xa-en", "KW": "xa-en", "QA": "xa-en", "BH": "xa-en", "OM": "xa-en", "JO": "xa-en",
    "EG": "xa-en", "US": "us-en", "GB": "uk-en", "CA": "ca-en", "AU": "au-en", "IN": "in-en", "DE": "de-de",
    "FR": "fr-fr", "TR": "tr-tr",
}

# Currency of a symbol / local abbreviation seen in a snippet.
CURRENCY_TOKENS = [
    (r"US\$|USD|\$", "USD"), (r"SAR|SR|ر\.?\s?س", "SAR"), (r"AED|د\.?\s?إ", "AED"), (r"EGP|E£|ج\.?\s?م", "EGP"),
    (r"KWD|KD|د\.?\s?ك", "KWD"), (r"QAR|QR|ر\.?\s?ق", "QAR"), (r"BHD|BD", "BHD"), (r"OMR", "OMR"), (r"JOD", "JOD"),
    (r"GBP|£", "GBP"), (r"EUR|€", "EUR"), (r"TRY|₺", "TRY"), (r"INR|₹", "INR"),
]
COUNTRY_CURRENCY = {"SA": "SAR", "AE": "AED", "EG": "EGP", "KW": "KWD", "QA": "QAR", "BH": "BHD", "OM": "OMR", "JO": "JOD", "US": "USD", "GB": "GBP", "TR": "TRY", "IN": "INR"}

LISTING_PATHS = ("/s?", "/search", "/category", "/categories", "/browse", "/results", "/sr?", "/c/", "/b/", "/cat/", "/collections/", "/brand/", "/brands/")
NUMBER = r"([0-9]{1,3}(?:[,\s][0-9]{3})*(?:\.[0-9]{1,2})?|[0-9]+(?:\.[0-9]{1,2})?)"
MAX_QUERY_WORDS = 10


@dataclass
class Offer:
    store: str
    title: str
    price: float
    currency: str
    url: str
    snippet: str = ""
    source: str = "snippet"  # jsonld | meta | microdata | snippet
    availability: str | None = None
    condition: str | None = None
    brand: str | None = None
    gtin: str | None = None
    sku: str | None = None


@dataclass
class SearchReport:
    query: str
    queries: list[str] = field(default_factory=list)
    offers: list[dict] = field(default_factory=list)
    fetched: list[str] = field(default_factory=list)
    skipped_robots: int = 0
    errors: list[str] = field(default_factory=list)


def scraper_available() -> bool:
    try:
        from ddgs import DDGS  # noqa: F401
    except ImportError:
        return False
    return True


def host_of(url: str) -> str | None:
    try:
        host = urlparse(url).hostname
    except ValueError:
        return None
    return re.sub(r"^www\.", "", host.lower()) if host and "." in host else None


def trusted(host: str, domains: list[str]) -> bool:
    for domain in domains:
        domain = re.sub(r"^www\.", "", domain.strip().lower())
        if domain and (host == domain or host.endswith("." + domain)):
            return True
    return False


def looks_like_listing(url: str) -> bool:
    lowered = url.lower()
    return any(fragment in lowered for fragment in LISTING_PATHS)


def normalize_query(text: str) -> str:
    text = re.sub(r"<[^>]+>", " ", text or "")
    text = re.sub(r"[\[\]{}()|\\,;:!?\"'“”…]+", " ", text)
    words = [w for w in text.split() if w.strip("-_.")]
    return " ".join(words[:MAX_QUERY_WORDS]).strip()


def parse_number(raw: str) -> float | None:
    raw = raw.strip().replace(" ", " ")
    # "1.299,00" (comma decimals) vs "1,299.00"
    if re.fullmatch(r"[0-9]{1,3}(\.[0-9]{3})+,[0-9]{1,2}", raw):
        raw = raw.replace(".", "").replace(",", ".")
    raw = raw.replace(",", "").replace(" ", "")
    try:
        value = float(raw)
    except ValueError:
        return None
    return value if 0.5 <= value <= 10_000_000 else None


def snippet_price(text: str, country_currency: str | None) -> tuple[float, str] | None:
    """First "<currency> <amount>" or "<amount> <currency>" in a snippet."""
    for pattern, code in CURRENCY_TOKENS:
        for regex in (rf"(?:{pattern})\s?{NUMBER}", rf"{NUMBER}\s?(?:{pattern})(?![A-Za-z])"):
            match = re.search(regex, text)
            if match:
                value = parse_number(match.group(1))
                if value is not None:
                    # A bare "$" outside the US is ambiguous; keep it only for USD markets.
                    if code == "USD" and match.group(0).strip().startswith("$") and country_currency not in (None, "USD"):
                        continue
                    return value, code
    return None


def _first(value):
    return value[0] if isinstance(value, list) and value else value


def _jsonld_products(soup: BeautifulSoup) -> list[dict]:
    found: list[dict] = []

    def walk(node):
        if isinstance(node, list):
            for item in node:
                walk(item)
        elif isinstance(node, dict):
            kind = node.get("@type")
            kinds = kind if isinstance(kind, list) else [kind]
            if "Product" in kinds or "ProductGroup" in kinds:
                found.append(node)
            for key in ("@graph", "mainEntity", "itemListElement"):
                if key in node:
                    walk(node[key])

    for script in soup.find_all("script", type="application/ld+json"):
        try:
            walk(json.loads(script.string or script.get_text() or "{}"))
        except (json.JSONDecodeError, TypeError):
            continue
    return found


def _short(value) -> str | None:
    if value is None:
        return None
    value = str(value).rsplit("/", 1)[-1].strip()
    return value or None


def extract(html: str, url: str) -> Offer | None:
    soup = BeautifulSoup(html, "lxml")
    host = host_of(url) or "unknown"
    site = soup.find("meta", property="og:site_name")
    store = (site.get("content") if site else None) or host

    for product in _jsonld_products(soup):
        offers = _first(product.get("offers"))
        if isinstance(offers, dict) and offers.get("@type") == "AggregateOffer" and "price" not in offers:
            offers = {**offers, "price": offers.get("lowPrice")}
        if not isinstance(offers, dict):
            continue
        price = parse_number(str(offers.get("price", "")))
        currency = str(offers.get("priceCurrency") or "").upper()
        if price is None or not re.fullmatch(r"[A-Z]{3}", currency):
            continue
        brand = product.get("brand")
        return Offer(
            store=str(store)[:80], title=str(product.get("name") or "")[:200], price=price, currency=currency, url=url,
            source="jsonld", availability=_short(offers.get("availability")), condition=_short(offers.get("itemCondition")),
            brand=(brand.get("name") if isinstance(brand, dict) else brand) or None,
            gtin=str(product.get("gtin13") or product.get("gtin") or product.get("gtin12") or product.get("gtin14") or "") or None,
            sku=str(product.get("sku") or product.get("mpn") or "") or None,
        )

    def meta(*names):
        for name in names:
            tag = soup.find("meta", property=name) or soup.find("meta", attrs={"name": name})
            if tag and tag.get("content"):
                return tag["content"]
        return None

    amount = meta("product:price:amount", "og:price:amount")
    currency = (meta("product:price:currency", "og:price:currency") or "").upper()
    title = meta("og:title") or (soup.title.string if soup.title else "") or ""
    if amount and re.fullmatch(r"[A-Z]{3}", currency) and (price := parse_number(amount)) is not None:
        return Offer(store=str(store)[:80], title=title.strip()[:200], price=price, currency=currency, url=url, source="meta", availability=meta("product:availability", "og:availability"))

    price_tag = soup.find(attrs={"itemprop": "price"})
    currency_tag = soup.find(attrs={"itemprop": "priceCurrency"})
    if price_tag and currency_tag:
        raw = price_tag.get("content") or price_tag.get_text(" ", strip=True)
        code = (currency_tag.get("content") or currency_tag.get_text(strip=True) or "").upper()
        if re.fullmatch(r"[A-Z]{3}", code) and (price := parse_number(raw or "")) is not None:
            return Offer(store=str(store)[:80], title=title.strip()[:200], price=price, currency=code, url=url, source="microdata")

    return None


class RobotsCache:
    def __init__(self, client: httpx.AsyncClient, agent: str):
        self.client = client
        self.agent = agent
        self.rules: dict[str, RobotFileParser | None] = {}
        self.locks: dict[str, asyncio.Lock] = {}

    async def allowed(self, url: str) -> bool:
        parsed = urlparse(url)
        origin = f"{parsed.scheme}://{parsed.netloc}"
        async with self.locks.setdefault(origin, asyncio.Lock()):
            if origin not in self.rules:
                parser = RobotFileParser()
                try:
                    response = await self.client.get(origin + "/robots.txt", timeout=4.0)
                    if response.status_code >= 500:
                        self.rules[origin] = None  # server error: treat as "disallow all" (RFC 9309)
                    elif response.status_code >= 400:
                        parser.parse([])  # no robots.txt: allowed
                        self.rules[origin] = parser
                    else:
                        parser.parse(response.text.splitlines())
                        self.rules[origin] = parser
                except httpx.HTTPError:
                    self.rules[origin] = None
        rules = self.rules[origin]
        return rules is not None and rules.can_fetch(self.agent, url)


def _ddgs_search(queries: list[str], region: str, per_query: int) -> tuple[list[dict], list[str]]:
    from ddgs import DDGS

    results: list[dict] = []
    errors: list[str] = []
    seen: set[str] = set()
    ddgs = DDGS(timeout=10)
    for query in queries:
        try:
            for row in ddgs.text(query, region=region, safesearch="moderate", max_results=per_query) or []:
                url = row.get("href") or row.get("url") or ""
                if url and url not in seen:
                    seen.add(url)
                    results.append(row)
        except Exception as exc:  # noqa: BLE001 - ddgs raises many types
            errors.append(f"{type(exc).__name__}: {str(exc)[:160]}")
    return results, errors


def build_queries(query: str, gtin: str | None, model: str | None, domains: list[str], limit: int = 8) -> list[str]:
    base = normalize_query(query)
    queries: list[str] = []
    if domains:
        for domain in domains[:limit]:
            queries.append(f"{base} site:{domain}")
        if gtin:
            queries.append(f"{gtin} " + " OR ".join(f"site:{d}" for d in domains[:4]))
    else:
        queries += [f'"{base}" price', f"{base} buy online"]
        if model:
            queries.append(f"{model} price")
        if gtin:
            queries.append(f"{gtin} price")
    return queries


async def search(query: str, country: str | None, domains: list[str], gtin: str | None = None, model: str | None = None, max_results: int = 12) -> SearchReport:
    cfg = settings()
    country = (country or "").upper() or None
    domains = [d.strip().lower() for d in domains if d and d.strip()]
    report = SearchReport(query=normalize_query(query))
    report.queries = build_queries(query, gtin, model, domains)
    region = REGIONS.get(country or "", "wt-wt")
    local_currency = COUNTRY_CURRENCY.get(country or "")

    results, errors = await asyncio.to_thread(_ddgs_search, report.queries, region, 6 if domains else 10)
    report.errors.extend(errors)
    if not results and errors and len(errors) == len(report.queries):
        raise RuntimeError("Web search is unavailable: " + errors[-1])

    candidates = []
    for row in results:
        url = row.get("href") or row.get("url") or ""
        host = host_of(url)
        if not host or not url.startswith("https://") or looks_like_listing(url):
            continue
        if domains and not trusted(host, domains):
            continue
        candidates.append(row)

    # One page per host first (spreads the fetches over retailers), then the rest.
    ordered, later, hosts = [], [], set()
    for row in candidates:
        host = host_of(row.get("href") or row.get("url"))
        (later if host in hosts else ordered).append(row)
        hosts.add(host)
    to_fetch = (ordered + later)[: cfg.scraper_max_pages]

    headers = {"User-Agent": cfg.scraper_user_agent, "Accept": "text/html,application/xhtml+xml", "Accept-Language": "en,ar;q=0.8"}
    semaphore = asyncio.Semaphore(max(1, cfg.scraper_concurrency))
    host_locks: dict[str, asyncio.Lock] = {}
    offers: dict[str, Offer] = {}

    async with httpx.AsyncClient(headers=headers, follow_redirects=True, timeout=cfg.scraper_page_timeout) as client:
        robots = RobotsCache(client, cfg.scraper_user_agent)

        async def fetch(row: dict) -> None:
            url = row.get("href") or row.get("url") or ""
            host = host_of(url) or ""
            snippet = f"{row.get('title') or ''} — {row.get('body') or ''}".strip(" —")
            lock = host_locks.setdefault(host, asyncio.Lock())
            async with semaphore, lock:
                offer = None
                if await robots.allowed(url):
                    try:
                        async with client.stream("GET", url) as response:
                            if response.status_code < 400 and "html" in response.headers.get("content-type", "html"):
                                body = b""
                                async for chunk in response.aiter_bytes():
                                    body += chunk
                                    if len(body) > cfg.scraper_max_bytes:
                                        break
                                report.fetched.append(url)
                                offer = extract(body.decode(response.encoding or "utf-8", errors="replace"), str(response.url))
                    except httpx.HTTPError as exc:
                        report.errors.append(f"{host}: {type(exc).__name__}")
                else:
                    report.skipped_robots += 1

                if offer is None:
                    found = snippet_price(snippet, local_currency)
                    if found is not None:
                        offer = Offer(store=host, title=str(row.get("title") or "")[:200], price=found[0], currency=found[1], url=url)
                if offer is not None:
                    offer.snippet = snippet[:400]
                    offers.setdefault(offer.url, offer)

        await asyncio.gather(*(fetch(row) for row in to_fetch))

    report.offers = [asdict(offer) for offer in list(offers.values())[:max_results]]
    return report
