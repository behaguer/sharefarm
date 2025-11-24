import pandas as pd
import ftplib
import os

# Define the FTP server and file to download
FTP_HOST = "ftp.nasdaqtrader.com"
FTP_DIR = "SymbolDirectory"
FILE_NAME = "nasdaqlisted.txt"

# Set the output directory for the downloaded file
DOWNLOAD_DIR = "..\\processing\\"  # Downloads to the processing directory
OUTPUT_PATH = os.path.join("..\\tickers\\", FILE_NAME)

def download_nasdaq_tickers():
    """Downloads the Nasdaq-listed ticker file from the Nasdaq FTP server."""
    try:
        # Ensure the processing directory exists
        os.makedirs(DOWNLOAD_DIR, exist_ok=True)
        
        print(f"Connecting to FTP server at {FTP_HOST}...")
        with ftplib.FTP(FTP_HOST) as ftp:
            ftp.login("anonymous", "")
            ftp.cwd(FTP_DIR)

            print(f"Downloading {FILE_NAME}...")
            with open(os.path.join(DOWNLOAD_DIR, FILE_NAME), "wb") as file:
                ftp.retrbinary(f"RETR {FILE_NAME}", file.write)
            
            print(f"Successfully downloaded {FILE_NAME} to {DOWNLOAD_DIR}")

    except ftplib.all_errors as e:
        print(f"Error during FTP download: {e}")
    except Exception as e:
        print(f"An unexpected error occurred: {e}")

if __name__ == "__main__":
    download_nasdaq_tickers()

def convert_to_csv(input_file="nasdaqlisted.txt", output_file="nasdaq_tickers.csv"):
    """Converts a pipe-delimited text file to a CSV file."""
    if not os.path.exists(os.path.join(DOWNLOAD_DIR, input_file)):
        print(f"Error: {os.path.join(DOWNLOAD_DIR, input_file)} not found. Please run the download script first.")
        return

    try:
        df = pd.read_csv(os.path.join(DOWNLOAD_DIR, input_file), sep='|')
        # Remove the last row which is a metadata note
        df = df.iloc[:-1] 
        # Save CSV to processing folder, not tickers folder
        df.to_csv(os.path.join(DOWNLOAD_DIR, output_file), index=False)
        print(f"Successfully converted {input_file} to {output_file}")
    except Exception as e:
        print(f"Error converting file to CSV: {e}")

convert_to_csv()

def create_nasdaq_ticker_list(csv_file="nasdaq_tickers.csv", output_txt="_nasdaq_tickers.txt"):
    """Creates a text file with formatted Nasdaq tickers for yfinance."""
    # Read CSV from processing folder
    if not os.path.exists(os.path.join(DOWNLOAD_DIR, csv_file)):
        print(f"Error: {os.path.join(DOWNLOAD_DIR, csv_file)} not found. Please run the conversion script first.")
        return

    try:
        df = pd.read_csv(os.path.join(DOWNLOAD_DIR, csv_file))
        # Filter out NaN values and convert to string to avoid float + string errors
        tickers = df['Symbol'].dropna().astype(str).tolist()
        
        # Remove any empty strings or invalid tickers
        tickers = [ticker.strip() for ticker in tickers if ticker.strip() and ticker.strip() != 'nan']
        
        # For NASDAQ tickers, no suffix is needed for most major stocks
        # yfinance can handle NASDAQ tickers without suffix for major stocks
        formatted_tickers = tickers

        with open(os.path.join("..\\tickers\\", output_txt), 'w') as f:
            for ticker in formatted_tickers:
                f.write(ticker + '\n')

        print(f"Successfully created ticker list with {len(formatted_tickers)} tickers in {os.path.join('..\\tickers\\', output_txt)}")

    except Exception as e:
        print(f"Error creating ticker list: {e}")

create_nasdaq_ticker_list()
