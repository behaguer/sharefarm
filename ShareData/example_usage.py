"""
Example usage of the Stock Data Management System
"""

from stock_processor import StockDataProcessor
import logging

# Setup logging
logging.basicConfig(level=logging.INFO)

def main():
    # Initialize the processor
    processor = StockDataProcessor()
    
    # Setup database (run once)
    print("Setting up database...")
    if processor.setup_database():
        print("✅ Database setup successful!")
    else:
        print("❌ Database setup failed!")
        return
    
    # Example 1: Process a few individual tickers
    print("\n📈 Processing individual tickers...")
    custom_tickers = ["AAPL", "MSFT", "GOOGL"]
    summary = processor.process_tickers(custom_tickers, period="14d")
    processor.print_summary(summary)
    
    # Example 2: Process ASX tickers (first 50 for demo)
    print("\n🇦🇺 Processing ASX tickers...")
    asx_tickers = processor.ticker_manager.get_asx_tickers()[:50]  # Limit for demo
    summary = processor.process_tickers(asx_tickers, period="7d")
    processor.print_summary(summary)
    
    # Example 3: Get database summary
    print("\n📊 Database Summary:")
    summary = processor.get_stock_summary()
    if 'error' not in summary:
        print(f"Total tickers in database: {summary['total_tickers']}")
        print(f"Total records: {summary['total_records']}")
        print(f"Sample tickers: {', '.join(summary['tickers'])}")
    
    # Example 4: Get specific ticker info
    print("\n🔍 AAPL Summary:")
    aapl_summary = processor.get_stock_summary("AAPL")
    if 'error' not in aapl_summary:
        print(f"Records: {aapl_summary['total_records']}")
        print(f"Date range: {aapl_summary['date_range']['start']} to {aapl_summary['date_range']['end']}")
        if aapl_summary['latest_price']:
            print(f"Latest price: ${aapl_summary['latest_price']:.2f}")

if __name__ == "__main__":
    main()