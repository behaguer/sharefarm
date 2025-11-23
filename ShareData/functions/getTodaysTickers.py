import yfinance as yf
from _tickers import tickers
import mysql.connector
import pandas as pd

# Database configuration - update these with your MySQL credentials
DB_CONFIG = {
    'host': 'localhost',
    'user': 'root',
    'password': '',  # Update with your MySQL password
    'database': 'sharefarm'
}

def save_to_database(ticker, data):
    """Save stock data to MySQL database"""
    try:
        conn = mysql.connector.connect(**DB_CONFIG)
        cursor = conn.cursor()
        
        insert_query = """
        INSERT IGNORE INTO stock_prices 
        (ticker, date, open_price, high_price, low_price, close_price, volume, dividends, stock_splits)
        VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s)
        """
        
        rows_inserted = 0
        for index, row in data.iterrows():
            date = index.date()  # Convert timestamp to date
            values = (
                ticker,
                date,
                float(row['Open']) if pd.notna(row['Open']) else None,
                float(row['High']) if pd.notna(row['High']) else None,
                float(row['Low']) if pd.notna(row['Low']) else None,
                float(row['Close']) if pd.notna(row['Close']) else None,
                int(row['Volume']) if pd.notna(row['Volume']) else None,
                float(row['Dividends']) if pd.notna(row['Dividends']) else None,
                float(row['Stock Splits']) if pd.notna(row['Stock Splits']) else None
            )
            cursor.execute(insert_query, values)
            rows_inserted += cursor.rowcount
        
        conn.commit()
        print(f"Saved {rows_inserted} records for {ticker} to database")
        
    except mysql.connector.Error as err:
        print(f"Database error for {ticker}: {err}")
    finally:
        if conn.is_connected():
            cursor.close()
            conn.close()

delisted_tickers = []

for ticker in tickers:
    print(f"\nProcessing {ticker}...")
    
    try:
        dat = yf.Ticker(ticker)
        data = dat.history(period="14d")
        
        if data.empty:
            print(f"Warning: No data found for ticker {ticker}. It may be delisted.")
            delisted_tickers.append(ticker)
        else:
            print(f"Retrieved {len(data)} days of data for {ticker}")
            # Show first few rows for verification
            print(data.head(3))
            
            # Save to database
            save_to_database(ticker, data)
            
    except Exception as e:
        print(f"Error processing {ticker}: {e}")
        delisted_tickers.append(ticker)

if delisted_tickers:
    print(f"\nDelisted/Error tickers: {delisted_tickers}")
else:
    print("\nAll tickers processed successfully.")