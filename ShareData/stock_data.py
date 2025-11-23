import yfinance as yf
import pandas as pd
import logging
from typing import List, Dict, Tuple, Optional
from config import DEFAULT_PERIOD, EXCHANGE_SUFFIXES

logger = logging.getLogger(__name__)

class StockDataFetcher:
    """Handles fetching stock data from various sources"""
    
    def __init__(self):
        self.failed_tickers = []
        self.delisted_tickers = []
    
    def fetch_ticker_data(self, ticker: str, period: str = DEFAULT_PERIOD) -> Tuple[pd.DataFrame, bool]:
        """
        Fetch stock data for a single ticker
        Returns: (DataFrame, success_flag)
        """
        try:
            logger.info(f"Fetching data for {ticker}")
            stock = yf.Ticker(ticker)
            data = stock.history(period=period)
            
            if data.empty:
                logger.warning(f"No data found for ticker {ticker}. It may be delisted.")
                self.delisted_tickers.append(ticker)
                return pd.DataFrame(), False
            
            logger.info(f"Retrieved {len(data)} days of data for {ticker}")
            return data, True
            
        except Exception as e:
            logger.error(f"Error fetching data for {ticker}: {e}")
            self.failed_tickers.append(ticker)
            return pd.DataFrame(), False
    
    def fetch_multiple_tickers(self, tickers: List[str], period: str = DEFAULT_PERIOD) -> Dict[str, pd.DataFrame]:
        """
        Fetch stock data for multiple tickers
        Returns: Dictionary mapping ticker to DataFrame
        """
        results = {}
        
        for ticker in tickers:
            data, success = self.fetch_ticker_data(ticker, period)
            if success:
                results[ticker] = data
        
        return results
    
    def get_ticker_info(self, ticker: str) -> Dict:
        """Get additional information about a ticker"""
        try:
            stock = yf.Ticker(ticker)
            info = stock.info
            return info
        except Exception as e:
            logger.error(f"Error getting info for {ticker}: {e}")
            return {}
    
    def reset_error_lists(self):
        """Reset the failed and delisted ticker lists"""
        self.failed_tickers = []
        self.delisted_tickers = []
    
    def get_error_summary(self) -> Dict[str, List[str]]:
        """Get summary of failed and delisted tickers"""
        return {
            'failed': self.failed_tickers.copy(),
            'delisted': self.delisted_tickers.copy()
        }

class TickerManager:
    """Manages ticker lists from various sources"""
    
    @staticmethod
    def load_tickers_from_file(filepath: str) -> List[str]:
        """Load tickers from a text file (one ticker per line)"""
        try:
            with open(filepath, 'r') as f:
                tickers = [line.strip() for line in f if line.strip()]
            logger.info(f"Loaded {len(tickers)} tickers from {filepath}")
            return tickers
        except FileNotFoundError:
            logger.error(f"Ticker file not found: {filepath}")
            return []
        except Exception as e:
            logger.error(f"Error loading tickers from {filepath}: {e}")
            return []
    
    @staticmethod
    def load_tickers_from_python(module_path: str, variable_name: str = 'tickers') -> List[str]:
        """Load tickers from a Python file"""
        try:
            import importlib.util
            spec = importlib.util.spec_from_file_location("ticker_module", module_path)
            module = importlib.util.module_from_spec(spec)
            spec.loader.exec_module(module)
            
            tickers = getattr(module, variable_name, [])
            logger.info(f"Loaded {len(tickers)} tickers from {module_path}")
            return tickers
        except Exception as e:
            logger.error(f"Error loading tickers from {module_path}: {e}")
            return []
    
    @staticmethod
    def format_tickers_for_exchange(tickers: List[str], exchange: str) -> List[str]:
        """Format tickers with appropriate exchange suffix"""
        suffix = EXCHANGE_SUFFIXES.get(exchange.lower(), '')
        if not suffix:
            return tickers
        
        formatted = []
        for ticker in tickers:
            if not ticker.endswith(suffix):
                formatted.append(f"{ticker}{suffix}")
            else:
                formatted.append(ticker)
        
        return formatted
    
    @staticmethod
    def get_asx_tickers() -> List[str]:
        """Fetch ASX tickers from official source"""
        try:
            url = 'http://www.asx.com.au/asx/research/ASXListedCompanies.csv'
            asx_data = pd.read_csv(url, skiprows=1)
            base_tickers = asx_data['ASX code'].tolist()
            # Format for yfinance
            formatted_tickers = [f"{ticker}.AX" for ticker in base_tickers]
            logger.info(f"Fetched {len(formatted_tickers)} ASX tickers")
            return formatted_tickers
        except Exception as e:
            logger.error(f"Error fetching ASX tickers: {e}")
            return []
    
    @staticmethod
    def get_nzx_tickers() -> List[str]:
        """Fetch NZX tickers from Hugging Face dataset"""
        try:
            nzx_data = pd.read_csv("hf://datasets/ThunderDrag/New-Zealand-Stock-Symbols-and-Metadata/newzealand.csv")
            base_tickers = nzx_data['ticker'].tolist()
            # Format for yfinance
            formatted_tickers = [f"{ticker}.NZ" for ticker in base_tickers]
            logger.info(f"Fetched {len(formatted_tickers)} NZX tickers")
            return formatted_tickers
        except Exception as e:
            logger.error(f"Error fetching NZX tickers: {e}")
            return []