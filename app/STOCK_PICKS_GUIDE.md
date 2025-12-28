# Stock Picks System - How It Works

## Overview
The Stock Picks feature allows users to select up to 5 tickers from 10,000+ available stocks across ASX, NZX, NASDAQ, NYSE exchanges, **plus popular cryptocurrencies**, with real-time price integration using your existing Python ShareData system.

## 🚀 New: Cryptocurrency Support

**Available Cryptocurrencies:**
- **Bitcoin (BTC-USD)** - $87,789.55
- **Ethereum (ETH-USD)** - $2,941.29  
- **Cardano (ADA-USD)**
- **Solana (SOL-USD)**
- **Polygon (MATIC-USD)**
- **Dogecoin (DOGE-USD)**
- **And 40+ more popular coins**

**How it works:**
- Crypto prices fetched from Yahoo Finance (same as stocks)
- Real-time USD pricing with robust ticker variant handling
- Stored in same database with same caching benefits
- Searchable alongside stocks in the same interface

## How Price Fetching Works

### 🎯 **Smart Cache-First System**

1. **Database Check First** (Fast - ~50ms)
   - System checks if the ticker exists in your ShareData MySQL database
   - If recent price data exists (within 30 days), returns immediately
   - Example: `AAPL` → Found in database → Returns `$271.49` instantly

2. **Fetch-on-Demand** (Slower - ~2-5 seconds)  
   - If no data exists, Python ShareData system fetches from external sources
   - Data is saved to database for future fast retrieval
   - Example: `XRO.AX` → Not in database → Fetches from Yahoo Finance → Saves to database

3. **Subsequent Requests** (Fast)
   - Once fetched, all future requests are instant from database cache
   - Example: `XRO.AX` → Now cached → Returns instantly

## Current Database Status

## User Experience

### When Selecting Stocks:

**Stocks WITH cached prices:**
- Show immediate price: `$271.49 USD`
- Display update timestamp: `Updated 2 days ago`
- Status badge: Green ✅

**Stocks WITHOUT cached prices:**
- Show status: `Not cached`  
- Help text: `Click "Refresh Prices" to fetch current data`
- Status badge: Amber ⚠️

### Refresh Prices Button:
- Appears when you have stocks without cached prices
- Triggers Python ShareData system to fetch missing prices
- Shows loading state: `Fetching latest prices...`
- Takes 2-5 seconds per ticker (runs in parallel)

## Technical Commands

### Fetch Stock Prices for Portfolio:
```bash
# Fetch last 30 days for all tickers in positions table
php artisan stocks:fetch-prices

# Fetch last 7 days only
php artisan stocks:fetch-prices --days=7

# Fetch specific ticker for last 30 days
php artisan stocks:fetch-prices --ticker=AAPL --days=30

# Fetch Australian stock
php artisan stocks:fetch-prices --ticker=CSL.AX --days=30

# Fetch Cryptocurrency  
php artisan stocks:fetch-prices --ticker=BTC-USD --days=30

# Fetch multiple cryptos
php artisan stocks:fetch-prices --ticker=BTC-USD,ETH-USD,ADA-USD --days=7

# Fetch Todays Closing prices (includes crypto)
php artisan stocks:fetch-prices --today
```

### Debug Individual Tickers:
```bash
# Test if ticker exists and fetch if needed
php artisan test:stock-price AAPL NASDAQ

# Test ASX ticker
php artisan test:stock-price XRO ASX

# Test Crypto ticker
php artisan test:stock-price BTC-USD CRYPTO
```

### Check Database Status:
```bash
# Test database connection and show stats
php artisan test:stock-price
```

```bash
# Fetch today's rates (auto-stores in database)
php artisan exchange-rates:fetch --currencies=AUD,NZD
```

## Expected Behavior Examples

### Scenario 1: Select AAPL (cached)
1. User selects `AAPL` from search
2. ✅ System finds price in database instantly
3. Shows: `AAPL - $271.49 USD - Updated 2 days ago`

### Scenario 2: Select BTC-USD (crypto)  
1. User selects `BTC-USD` from crypto section
2. ✅ System fetches current price: `BTC-USD - $87,789.55 USD - Updated just now`
3. User can now track Bitcoin alongside stocks

### Scenario 3: Select GOOG (not cached)  
1. User selects `GOOG` from search
2. ⚠️ System shows: `GOOG - Not cached - Click "Refresh Prices"`
3. User clicks "Refresh Prices" button
4. 🔄 System shows: `Fetching latest prices from external sources...`
5. ✅ After 3 seconds: `GOOG - $178.32 USD - Updated just now`

### Scenario 4: Select GOOG again (now cached)
1. User selects `GOOG` again later
2. ✅ System finds cached price instantly  
3. Shows: `GOOG - $178.32 USD - Updated 5 minutes ago`

## Benefits of This System

- **⚡ Performance**: Cached prices load instantly
- **💰 Cost-Effective**: Only fetches data when needed  
- **📊 Always Fresh**: Can refresh any ticker on-demand
- **🔄 Persistent**: Once fetched, data stays available
- **🛡️ Reliable**: Uses your existing ShareData infrastructure
- **🪙 Multi-Asset**: Mix stocks and crypto in the same portfolio
- **🌍 Global**: ASX, NZX, NASDAQ, NYSE, and Crypto markets

## Mixed Portfolio Example

Your portfolio can now include:
- **Traditional Stocks**: `AAPL ($271.49)`, `GOOGL ($313.51)`, `CSL.AX (A$171.48)`
- **Cryptocurrencies**: `BTC-USD ($87,789.55)`, `ETH-USD ($2,941.29)`
- **All tracked together** with unified performance metrics

## Portfolio Price Management

### Automated Price Fetching
The new `stocks:fetch-prices` command automatically fetches historical price data for all stocks in your current positions:

- **Auto-discovery**: Reads tickers from positions table
- **Multi-source**: Uses Alpha Vantage (premium) + Yahoo Finance (free fallback)  
- **Smart currency detection**: AUD (.AX), NZD (.NZ), USD (default)
- **Historical data**: Fetch 1-365 days of OHLC price history
- **Progress tracking**: Visual progress bar and error reporting
- **Rate limiting**: Built-in delays to respect API limits

### Data Sources Configuration
**✅ Working Sources:**
- **Yahoo Finance v8 API**: Free, reliable, no API key needed
- **Alpha Vantage**: Premium option (add to `.env`):
```env
ALPHA_VANTAGE_API_KEY=your_api_key_here
```

The command automatically uses Yahoo Finance as the primary source with Alpha Vantage as an optional premium upgrade.

### Scheduled Updates
Recommended cron schedule for keeping prices current:
```bash
# Daily at 6 AM - fetch last 7 days for all positions
0 6 * * * php artisan stocks:fetch-prices --days=7

# Weekly on Sundays - fetch last 30 days for comprehensive update
0 6 * * 0 php artisan stocks:fetch-prices --days=30
```

## Notes

- The system is working **exactly as designed**
- "Not cached" status is **normal** for new tickers
- First fetch takes longer, all subsequent requests are instant
- Your ShareData system successfully fetches and stores new price data
- The interface clearly shows which prices are available vs need fetching
- **NEW**: Portfolio stocks can now fetch comprehensive historical data for performance tracking