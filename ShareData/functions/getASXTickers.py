import pandas as pd

# Direct URL to the ASX listed companies CSV file
url = 'http://www.asx.com.au/asx/research/ASXListedCompanies.csv'

# Download the file and read it into a pandas DataFrame, skipping initial rows
asx_data = pd.read_csv(url, skiprows=1)

# The first column contains the ticker symbols
asx_tickers = asx_data['ASX code'].tolist()

# Save to file for use in other scripts
with open('..\\tickers\\_asx_tickers.txt', 'w') as f:
    for ticker in asx_tickers:
        f.write(ticker + '\n')

# Print the list of tickers
print(asx_tickers[:10]) # Print the first 10 tickers as an example
print(f"Total number of tickers: {len(asx_tickers)}")

print(f"\nTickers saved to _asx_tickers.txt")