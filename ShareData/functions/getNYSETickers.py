import ftplib
import os
import pandas as pd

# --- Download Script ---
# Define the FTP server and file to download
FTP_HOST = "ftp.nasdaqtrader.com"
FTP_DIR = "SymbolDirectory"
FILE_NAME = "otherlisted.txt"
DOWNLOADED_PATH_TXT = os.path.join("..\\processing\\", FILE_NAME)
OUTPUT_PATH_TXT = os.path.join("..\\tickers\\", FILE_NAME)

def download_other_tickers():
    """Downloads the 'otherlisted.txt' file from the Nasdaq FTP server."""
    try:
        print(f"Connecting to FTP server at {FTP_HOST}...")
        with ftplib.FTP(FTP_HOST) as ftp:
            ftp.login("anonymous", "")
            ftp.cwd(FTP_DIR)

            print(f"Downloading {FILE_NAME}...")
            with open(DOWNLOADED_PATH_TXT, "wb") as file:
                ftp.retrbinary(f"RETR {FILE_NAME}", file.write)
            
            print(f"Successfully downloaded {FILE_NAME} to {DOWNLOADED_PATH_TXT}")

    except ftplib.all_errors as e:
        print(f"Error during FTP download: {e}")
    except Exception as e:
        print(f"An unexpected error occurred: {e}")

# --- Filter and Convert Script ---
def filter_nyse_tickers(input_file="..\\processing\\otherlisted.txt", output_file="..\\processing\\nyse_tickers.csv"):
    """Filters for NYSE tickers from the 'otherlisted.txt' file and saves to a CSV."""
    if not os.path.exists(input_file):
        print(f"Error: {input_file} not found. Please run the download script first.")
        return

    try:
        # The file uses a pipe '|' delimiter
        df = pd.read_csv(input_file, sep='|')
        
        # The file has a trailing row of metadata to be removed
        df = df.iloc[:-1]

        # The 'Exchange' column indicates the listing exchange
        nyse_tickers = df[df['Exchange'] == 'N']
        
        # Save the filtered data to a new CSV file
        nyse_tickers.to_csv(output_file, index=False)
        
        print(f"Successfully filtered for NYSE tickers and saved to {output_file}")
    except Exception as e:
        print(f"Error converting file to CSV: {e}")

if __name__ == "__main__":
    download_other_tickers()
    filter_nyse_tickers()
# --- Create Ticker List Script ---
def create_nyse_ticker_list(csv_file="..\\processing\\nyse_tickers.csv", output_txt="..\\tickers\\_nyse_tickers.txt"):
    """Creates a text file with formatted NYSE tickers for yfinance."""
    if not os.path.exists(csv_file):
        print(f"Error: {csv_file} not found. Please run the conversion script first.")
        return

    try:
        df = pd.read_csv(csv_file)
        # Use 'ACT Symbol' column which contains the ticker symbols
        tickers = df['ACT Symbol'].dropna().astype(str).tolist()
        
        # Remove any empty strings or invalid tickers
        tickers = [ticker.strip() for ticker in tickers if ticker.strip() and ticker.strip() != 'nan']

        # Format tickers for yfinance (NYSE tickers typically do not need suffixes)
        formatted_tickers = [ticker for ticker in tickers]

        # Save to text file
        with open(output_txt, 'w') as f:
            for ticker in formatted_tickers:
                f.write(ticker + '\n')

        print(f"Successfully created ticker list with {len(formatted_tickers)} NYSE tickers in {output_txt}")
    except Exception as e:
        print(f"Error creating ticker list: {e}")

create_nyse_ticker_list()