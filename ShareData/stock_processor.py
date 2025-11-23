import logging
from typing import List, Optional, Dict
from database import DatabaseManager
from stock_data import StockDataFetcher, TickerManager
from config import DEFAULT_PERIOD, BATCH_SIZE

logger = logging.getLogger(__name__)

class StockDataProcessor:
    """Main application class that orchestrates stock data operations"""
    
    def __init__(self):
        self.db_manager = DatabaseManager()
        self.data_fetcher = StockDataFetcher()
        self.ticker_manager = TickerManager()
        
    def setup_database(self) -> bool:
        """Initialize the database and tables"""
        return self.db_manager.create_database_and_table()
    
    def process_tickers(self, tickers: List[str], period: str = DEFAULT_PERIOD, 
                       save_to_db: bool = True, batch_size: int = BATCH_SIZE) -> Dict:
        """
        Process a list of tickers: fetch data and optionally save to database
        Returns summary of operations
        """
        logger.info(f"Processing {len(tickers)} tickers")
        
        # Reset error tracking
        self.data_fetcher.reset_error_lists()
        
        processed_count = 0
        saved_count = 0
        total_records = 0
        
        # Process in batches to avoid overwhelming the API
        for i in range(0, len(tickers), batch_size):
            batch = tickers[i:i + batch_size]
            logger.info(f"Processing batch {i//batch_size + 1}: tickers {i+1} to {min(i+batch_size, len(tickers))}")
            
            # Fetch data for current batch
            batch_data = self.data_fetcher.fetch_multiple_tickers(batch, period)
            
            # Save to database if requested
            if save_to_db:
                for ticker, data in batch_data.items():
                    records_saved = self.db_manager.save_stock_data(ticker, data)
                    if records_saved > 0:
                        saved_count += 1
                        total_records += records_saved
            
            processed_count += len(batch_data)
        
        # Get error summary
        errors = self.data_fetcher.get_error_summary()
        
        summary = {
            'total_tickers': len(tickers),
            'processed_successfully': processed_count,
            'saved_to_db': saved_count,
            'total_records_saved': total_records,
            'failed_tickers': errors['failed'],
            'delisted_tickers': errors['delisted'],
            'error_count': len(errors['failed']) + len(errors['delisted'])
        }
        
        return summary
    
    def process_exchange_tickers(self, exchange: str, period: str = DEFAULT_PERIOD, 
                               save_to_db: bool = True) -> Dict:
        """Process all tickers from a specific exchange"""
        logger.info(f"Processing {exchange.upper()} exchange tickers")
        
        if exchange.lower() == 'asx':
            tickers = self.ticker_manager.get_asx_tickers()
        elif exchange.lower() == 'nzx':
            tickers = self.ticker_manager.get_nzx_tickers()
        else:
            logger.error(f"Unsupported exchange: {exchange}")
            return {'error': f"Unsupported exchange: {exchange}"}
        
        if not tickers:
            logger.error(f"No tickers found for exchange: {exchange}")
            return {'error': f"No tickers found for exchange: {exchange}"}
        
        return self.process_tickers(tickers, period, save_to_db)
    
    def process_custom_ticker_list(self, source: str, period: str = DEFAULT_PERIOD, 
                                 save_to_db: bool = True) -> Dict:
        """Process tickers from a custom source (file or module)"""
        logger.info(f"Processing custom ticker list from: {source}")
        
        if source.endswith('.py'):
            tickers = self.ticker_manager.load_tickers_from_python(source)
        elif source.endswith('.txt'):
            tickers = self.ticker_manager.load_tickers_from_file(source)
        else:
            logger.error(f"Unsupported source format: {source}")
            return {'error': f"Unsupported source format: {source}"}
        
        if not tickers:
            logger.error(f"No tickers loaded from: {source}")
            return {'error': f"No tickers loaded from: {source}"}
        
        return self.process_tickers(tickers, period, save_to_db)
    
    def get_stock_summary(self, ticker: str = None) -> Dict:
        """Get summary of stock data in database"""
        try:
            if ticker:
                data = self.db_manager.get_stock_data(ticker=ticker)
                if data.empty:
                    return {'error': f'No data found for ticker: {ticker}'}
                
                return {
                    'ticker': ticker,
                    'total_records': len(data),
                    'date_range': {
                        'start': str(data['date'].min()),
                        'end': str(data['date'].max())
                    },
                    'latest_price': float(data.iloc[-1]['close_price']) if 'close_price' in data.columns else None
                }
            else:
                # Overall summary
                tickers = self.db_manager.get_unique_tickers()
                total_records = len(self.db_manager.get_stock_data())
                
                return {
                    'total_tickers': len(tickers),
                    'total_records': total_records,
                    'tickers': tickers[:10] if len(tickers) > 10 else tickers,
                    'showing_first': min(10, len(tickers)) if len(tickers) > 10 else len(tickers)
                }
                
        except Exception as e:
            logger.error(f"Error getting stock summary: {e}")
            return {'error': str(e)}
    
    def update_ticker_data(self, ticker: str, period: str = DEFAULT_PERIOD) -> Dict:
        """Update data for a specific ticker"""
        logger.info(f"Updating data for ticker: {ticker}")
        return self.process_tickers([ticker], period, save_to_db=True)
    
    def print_summary(self, summary: Dict):
        """Print a formatted summary of operations"""
        print("\n" + "="*50)
        print("STOCK DATA PROCESSING SUMMARY")
        print("="*50)
        
        if 'error' in summary:
            print(f"[ERROR] {summary['error']}")
            return
        
        print(f"[INFO] Total tickers processed: {summary['total_tickers']}")
        print(f"[SUCCESS] Successfully processed: {summary['processed_successfully']}")
        print(f"[DATABASE] Saved to database: {summary['saved_to_db']}")
        print(f"[RECORDS] Total records saved: {summary['total_records_saved']}")
        
        if summary['error_count'] > 0:
            print(f"\n[WARNING] Errors encountered: {summary['error_count']}")
            
            if summary['failed_tickers']:
                print(f"[FAILED] Failed tickers ({len(summary['failed_tickers'])}): {', '.join(summary['failed_tickers'][:5])}")
                if len(summary['failed_tickers']) > 5:
                    print(f"   ... and {len(summary['failed_tickers']) - 5} more")
            
            if summary['delisted_tickers']:
                print(f"[DELISTED] Delisted/No data tickers ({len(summary['delisted_tickers'])}): {', '.join(summary['delisted_tickers'][:5])}")
                if len(summary['delisted_tickers']) > 5:
                    print(f"   ... and {len(summary['delisted_tickers']) - 5} more")
        
        print("="*50)