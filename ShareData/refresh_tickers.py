#!/usr/bin/env python3
import csv
import io
import os
import urllib.request
from pathlib import Path


TICKER_DIR = Path(__file__).resolve().parent / "tickers"
USER_AGENT = "ShareFarm/1.0 ticker refresh"


def download_text(url: str) -> str:
    request = urllib.request.Request(url, headers={"User-Agent": USER_AGENT})
    with urllib.request.urlopen(request, timeout=60) as response:
        return response.read().decode("utf-8-sig")


def parse_asx(text: str) -> list[str]:
    lines = text.splitlines()
    header_index = next(
        (index for index, line in enumerate(lines) if line.startswith("Company name,ASX code,")),
        -1,
    )
    if header_index < 0:
        raise ValueError("ASX CSV header was not found")
    reader = csv.DictReader(lines[header_index:])
    return sorted({row["ASX code"].strip() for row in reader if row.get("ASX code", "").strip()})


def parse_nzx(text: str) -> list[str]:
    reader = csv.DictReader(io.StringIO(text))
    tickers = {row["ticker"].strip().upper() for row in reader if row.get("ticker", "").strip()}
    return sorted(ticker if ticker.endswith(".NZ") else f"{ticker}.NZ" for ticker in tickers)


def parse_pipe_file(text: str, symbol_column: str, exchange: str | None = None) -> list[str]:
    reader = csv.DictReader(io.StringIO(text), delimiter="|")
    tickers = set()
    for row in reader:
        if exchange and row.get("Exchange") != exchange:
            continue
        symbol = row.get(symbol_column, "").strip()
        if symbol and not symbol.startswith("File Creation Time"):
            tickers.add(symbol)
    return sorted(tickers)


def write_tickers(path: Path, tickers: list[str]) -> None:
    temporary_path = path.with_suffix(path.suffix + ".tmp")
    file_descriptor = os.open(str(temporary_path), os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o644)
    with os.fdopen(file_descriptor, "w", encoding="utf-8") as temporary_file:
        temporary_file.write("\n".join(tickers) + "\n")
    os.replace(temporary_path, path)


def main() -> int:
    sources = {
        "_asx_tickers.txt": lambda: parse_asx(
            download_text("https://www.asx.com.au/asx/research/ASXListedCompanies.csv")
        ),
        "_nzx_tickers.txt": lambda: parse_nzx(
            download_text(
                "https://huggingface.co/datasets/ThunderDrag/"
                "New-Zealand-Stock-Symbols-and-Metadata/resolve/main/"
                "newzealand.csv?download=true"
            )
        ),
        "_nasdaq_tickers.txt": lambda: parse_pipe_file(
            download_text("https://www.nasdaqtrader.com/dynamic/SymDir/nasdaqlisted.txt"),
            "Symbol",
        ),
        "_nyse_tickers.txt": lambda: parse_pipe_file(
            download_text("https://www.nasdaqtrader.com/dynamic/SymDir/otherlisted.txt"),
            "ACT Symbol",
            "N",
        ),
    }

    refreshed = {}
    for filename, loader in sources.items():
        print(f"Refreshing {filename}...", flush=True)
        tickers = loader()
        if not tickers:
            raise RuntimeError(f"No tickers returned for {filename}")
        refreshed[filename] = tickers

    TICKER_DIR.mkdir(parents=True, exist_ok=True)
    for filename, tickers in refreshed.items():
        write_tickers(TICKER_DIR / filename, tickers)
        print(f"Updated {filename}: {len(tickers)} tickers")

    return 0


if __name__ == "__main__":
    raise SystemExit(main())
