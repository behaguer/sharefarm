#!/usr/bin/env python3
"""
Stock Data Management CLI
A command-line interface for managing stock data operations
"""

import argparse
import logging
import sys
from stock_processor import StockDataProcessor
from config import LOG_LEVEL, LOG_FORMAT

def setup_logging():
    """Setup logging configuration"""
    logging.basicConfig(
        level=getattr(logging, LOG_LEVEL),
        format=LOG_FORMAT,
        handlers=[
            logging.StreamHandler(sys.stdout),
            logging.FileHandler('stock_data.log')
        ]
    )

def main():
    """Main CLI function"""
    setup_logging()
    logger = logging.getLogger(__name__)
    
    parser = argparse.ArgumentParser(description='Stock Data Management System')
    
    # Main commands
    subparsers = parser.add_subparsers(dest='command', help='Available commands')
    
    # Setup database command
    setup_parser = subparsers.add_parser('setup', help='Setup database and tables')
    
    # Process tickers commands
    process_parser = subparsers.add_parser('process', help='Process stock data')
    process_subparsers = process_parser.add_subparsers(dest='source', help='Data source')
    
    # Exchange-specific processing
    exchange_parser = process_subparsers.add_parser('exchange', help='Process exchange tickers')
    exchange_parser.add_argument('name', choices=['asx', 'nzx'], help='Exchange name')
    exchange_parser.add_argument('--period', default='14d', help='Data period (default: 14d)')
    exchange_parser.add_argument('--no-save', action='store_true', help='Don\'t save to database')
    
    # Custom file processing
    file_parser = process_subparsers.add_parser('file', help='Process tickers from file')
    file_parser.add_argument('filepath', help='Path to ticker file (.txt or .py)')
    file_parser.add_argument('--period', default='14d', help='Data period (default: 14d)')
    file_parser.add_argument('--no-save', action='store_true', help='Don\'t save to database')
    
    # Individual ticker processing
    ticker_parser = process_subparsers.add_parser('ticker', help='Process individual ticker')
    ticker_parser.add_argument('symbol', help='Ticker symbol')
    ticker_parser.add_argument('--period', default='14d', help='Data period (default: 14d)')
    ticker_parser.add_argument('--no-save', action='store_true', help='Don\'t save to database')
    
    # Summary commands
    summary_parser = subparsers.add_parser('summary', help='Get data summary')
    summary_parser.add_argument('--ticker', help='Get summary for specific ticker')
    
    # Update command
    update_parser = subparsers.add_parser('update', help='Update ticker data')
    update_parser.add_argument('ticker', help='Ticker symbol to update')
    update_parser.add_argument('--period', default='14d', help='Data period (default: 14d)')
    
    args = parser.parse_args()
    
    if not args.command:
        parser.print_help()
        return
    
    # Initialize processor
    processor = StockDataProcessor()
    
    try:
        if args.command == 'setup':
            logger.info("Setting up database...")
            if processor.setup_database():
                print("[SUCCESS] Database setup completed successfully!")
            else:
                print("[ERROR] Database setup failed!")
                sys.exit(1)
        
        elif args.command == 'process':
            if args.source == 'exchange':
                summary = processor.process_exchange_tickers(
                    args.name, 
                    args.period, 
                    not args.no_save
                )
            elif args.source == 'file':
                summary = processor.process_custom_ticker_list(
                    args.filepath, 
                    args.period, 
                    not args.no_save
                )
            elif args.source == 'ticker':
                summary = processor.process_tickers(
                    [args.symbol], 
                    args.period, 
                    not args.no_save
                )
            else:
                print("[ERROR] Please specify a data source (exchange, file, or ticker)")
                sys.exit(1)
            
            processor.print_summary(summary)
        
        elif args.command == 'summary':
            summary = processor.get_stock_summary(args.ticker)
            
            if 'error' in summary:
                print(f"[ERROR] {summary['error']}")
            else:
                print("\n[INFO] STOCK DATA SUMMARY")
                print("="*30)
                
                if args.ticker:
                    print(f"Ticker: {summary['ticker']}")
                    print(f"Total records: {summary['total_records']}")
                    print(f"Date range: {summary['date_range']['start']} to {summary['date_range']['end']}")
                    if summary['latest_price']:
                        print(f"Latest price: ${summary['latest_price']:.2f}")
                else:
                    print(f"Total tickers: {summary['total_tickers']}")
                    print(f"Total records: {summary['total_records']}")
                    print(f"Sample tickers: {', '.join(summary['tickers'])}")
                    if summary['showing_first'] < summary['total_tickers']:
                        print(f"(Showing first {summary['showing_first']} of {summary['total_tickers']})")
        
        elif args.command == 'update':
            logger.info(f"Updating ticker: {args.ticker}")
            summary = processor.update_ticker_data(args.ticker, args.period)
            processor.print_summary(summary)
        
    except Exception as e:
        logger.error(f"Application error: {e}")
        print(f"[ERROR] {e}")
        sys.exit(1)

if __name__ == '__main__':
    main()