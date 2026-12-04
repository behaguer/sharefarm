# Stock Data Management Application

A modular Python application for fetching, storing, and managing stock market data.

## Features

- **Multi-Exchange Support**: ASX, NZX, and custom ticker lists
- **Database Integration**: MySQL storage with automatic schema creation
- **Batch Processing**: Efficient processing of large ticker lists
- **Error Handling**: Comprehensive error tracking and reporting
- **CLI Interface**: Easy-to-use command-line interface
- **Modular Design**: Reusable components for different use cases

## Installation

1. Install required packages:
```bash
pip install yfinance mysql-connector-python pandas
```

2. Update database configuration in `config.py`:
```python
DB_CONFIG = {
    'host': 'localhost',
    'user': 'root',
    'password': 'your_password',
    'database': 'sharefarm'
}
```

## Usage

### Refresh Ticker Lists

With Docker, refresh all supported exchange lists manually:

```bash
docker compose --profile python run --rm python-stock python refresh_tickers.py
```

This updates the ASX, NZX, NASDAQ, and NYSE files atomically. The Docker quick
start runs this automatically on its first successful setup.

Without Docker, run:

```bash
python refresh_tickers.py
```

### Setup Database
```bash
python main.py setup
```

### Process Exchange Data
```bash
# Process all ASX tickers
python main.py process exchange asx

# Process all NZX tickers
python main.py process exchange nzx --period 30d
```

### Process Custom Ticker Lists
```bash
# From text file
python main.py process file _asx_tickers.txt

# From Python file
python main.py process file _tickers.py
```

### Process Individual Tickers
```bash
python main.py process ticker AAPL
python main.py process ticker CSL.AX --period 1y
```

### Get Summaries
```bash
# Overall summary
python main.py summary

# Specific ticker summary
python main.py summary --ticker AAPL
```

### Update Data
```bash
python main.py update MSFT
```

## Module Structure

- **config.py**: Application configuration
- **database.py**: Database operations and management
- **stock_data.py**: Stock data fetching and ticker management
- **stock_processor.py**: Main application orchestration
- **main.py**: Command-line interface

## Legacy Scripts

Your existing scripts can still be used:
- `getTodaysTickers.py`: Now superseded by `python main.py process file _tickers.py`
- `getStock.py`: Now superseded by `python main.py process ticker SYMBOL`
- `getASXTickers.py`: Now integrated into `python main.py process exchange asx`
- `getNZXTickers.py`: Now integrated into `python main.py process exchange nzx`

## Examples

```bash
# Complete workflow
python main.py setup
python main.py process exchange asx
python main.py summary
python main.py update CSL.AX
```

## Logging

Logs are written to both console and `stock_data.log` file.