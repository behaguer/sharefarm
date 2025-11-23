import mysql.connector
import pandas as pd
import logging
from typing import Optional, List, Dict, Any
from config import DB_CONFIG

logger = logging.getLogger(__name__)

class DatabaseManager:
    """Manages database connections and operations for stock data"""
    
    def __init__(self, config: Dict[str, str] = None):
        self.config = config or DB_CONFIG
        
    def create_connection(self) -> mysql.connector.MySQLConnection:
        """Create and return a database connection"""
        try:
            conn = mysql.connector.connect(**self.config)
            return conn
        except mysql.connector.Error as err:
            logger.error(f"Database connection error: {err}")
            raise
    
    def create_database_and_table(self) -> bool:
        """Create database and table if they don't exist"""
        try:
            # Connect without specifying database first
            conn = mysql.connector.connect(
                host=self.config['host'],
                user=self.config['user'],
                password=self.config['password']
            )
            cursor = conn.cursor()
            
            # Create database if it doesn't exist
            cursor.execute(f"CREATE DATABASE IF NOT EXISTS {self.config['database']}")
            cursor.execute(f"USE {self.config['database']}")
            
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
            logger.info("Database and table created successfully")
            return True
            
        except mysql.connector.Error as err:
            logger.error(f"Database setup error: {err}")
            return False
        finally:
            if 'conn' in locals() and conn.is_connected():
                cursor.close()
                conn.close()
    
    def save_stock_data(self, ticker: str, data: pd.DataFrame) -> int:
        """Save stock data to MySQL database"""
        if data.empty:
            logger.warning(f"No data to save for ticker {ticker}")
            return 0
            
        try:
            conn = self.create_connection()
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
            logger.info(f"Saved {rows_inserted} records for {ticker} to database")
            return rows_inserted
            
        except mysql.connector.Error as err:
            logger.error(f"Database error for {ticker}: {err}")
            return 0
        finally:
            if 'conn' in locals() and conn.is_connected():
                cursor.close()
                conn.close()
    
    def get_stock_data(self, ticker: str = None, start_date: str = None, end_date: str = None) -> pd.DataFrame:
        """Retrieve stock data from database"""
        try:
            conn = self.create_connection()
            
            query = "SELECT * FROM stock_prices WHERE 1=1"
            params = []
            
            if ticker:
                query += " AND ticker = %s"
                params.append(ticker)
            
            if start_date:
                query += " AND date >= %s"
                params.append(start_date)
                
            if end_date:
                query += " AND date <= %s"
                params.append(end_date)
            
            query += " ORDER BY ticker, date"
            
            df = pd.read_sql(query, conn, params=params)
            return df
            
        except mysql.connector.Error as err:
            logger.error(f"Database query error: {err}")
            return pd.DataFrame()
        finally:
            if 'conn' in locals() and conn.is_connected():
                conn.close()
    
    def get_unique_tickers(self) -> List[str]:
        """Get list of unique tickers in the database"""
        try:
            conn = self.create_connection()
            cursor = conn.cursor()
            
            cursor.execute("SELECT DISTINCT ticker FROM stock_prices ORDER BY ticker")
            tickers = [row[0] for row in cursor.fetchall()]
            return tickers
            
        except mysql.connector.Error as err:
            logger.error(f"Database query error: {err}")
            return []
        finally:
            if 'conn' in locals() and conn.is_connected():
                cursor.close()
                conn.close()