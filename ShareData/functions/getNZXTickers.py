import pandas as pd

# Get NZX tickers from Hugging Face dataset
print("Fetching NZX tickers from dataset...")
nzx_data = pd.read_csv("hf://datasets/ThunderDrag/New-Zealand-Stock-Symbols-and-Metadata/newzealand.csv")

# Extract ticker symbols
base_tickers = nzx_data['ticker'].tolist()

# Format tickers for yfinance (add .NZ suffix for New Zealand exchange)
nzx_tickers = [ticker + '.NZ' for ticker in base_tickers]

# Print results
print(f"Successfully retrieved {len(nzx_tickers)} NZX tickers")
print(f"First 10 tickers: {nzx_tickers[:10]}")
print(f"Sample company info:")
print(nzx_data[['name', 'ticker', 'sector']].head())

# Save to file for use in other scripts
with open('..\\tickers\\_nzx_tickers.txt', 'w') as f:
    for ticker in nzx_tickers:
        f.write(ticker + '\n')

print(f"\nTickers saved to _nzx_tickers.txt")
