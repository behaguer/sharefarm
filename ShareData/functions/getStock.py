import yfinance as yf
import sys
import argparse
import mysql.connector
from datetime import datetime
import pandas as pd

# Database configuration - update these with your MySQL credentials
DB_CONFIG = {
    'host': 'localhost',
    'user': 'root',
    'password': '',  # Update with your MySQL password
    'database': 'sharefarm'
}

def create_database_and_table():
    """Create database and table if they don't exist"""
    try:
        # Connect without specifying database first
        conn = mysql.connector.connect(
            host=DB_CONFIG['host'],
            user=DB_CONFIG['user'],
            password=DB_CONFIG['password']
        )
        cursor = conn.cursor()
        
        # Create database if it doesn't exist
        cursor.execute(f"CREATE DATABASE IF NOT EXISTS {DB_CONFIG['database']}")
        cursor.execute(f"USE {DB_CONFIG['database']}")
        
        # Create table if it doesn't exist
        create_table_query = """
        CREATE TABLE IF NOT EXISTS stock_prices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticker VARCHAR(20) NOT NULL,
            date DATE NOT NULL,
            open_price DECIMAL(10, 4),
            high_price DECIMAL(10, 4),
            low_price DECIMAL(10, 4),
            close_price DECIMAL(10, 4),
            volume BIGINT,
            dividends DECIMAL(10, 4),
            stock_splits DECIMAL(10, 4),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_ticker_date (ticker, date)
        )
        """
        cursor.execute(create_table_query)
        conn.commit()
        print("Database and table created successfully")
        
    except mysql.connector.Error as err:
        print(f"Database setup error: {err}")
        return False
    finally:
        if conn.is_connected():
            cursor.close()
            conn.close()
    
    return True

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

# Parse command line arguments
parser = argparse.ArgumentParser(description='Get stock data for specified tickers and save to MySQL')
parser.add_argument('--tickers', required=True, help='Comma-separated list of tickers')
parser.add_argument('--setup-db', action='store_true', help='Setup database and table')
args = parser.parse_args()

# Setup database if requested
if args.setup_db:
    if create_database_and_table():
        print("Database setup completed")
    else:
        print("Database setup failed")
        sys.exit(1)

tickers = args.tickers.split(',')
delisted_tickers = []

for ticker in tickers:
    ticker = ticker.strip()  # Remove any whitespace
    print(f"\nProcessing {ticker}...")
    
    try:
        dat = yf.Ticker(ticker)
        data = dat.history(period="14d")
        
        if data.empty:
            print(f"Warning: No data found for ticker {ticker}. It may be delisted.")
            delisted_tickers.append(ticker)
        else:
            print(f"Retrieved {len(data)} days of data for {ticker}")
            print(data.head())  # Show first few rows
            
            # Save to database
            save_to_database(ticker, data)
            
    except Exception as e:
        print(f"Error processing {ticker}: {e}")
        delisted_tickers.append(ticker)

if delisted_tickers:
    print(f"\nDelisted/Error tickers: {delisted_tickers}")
else:
    print("\nAll tickers processed successfully.")