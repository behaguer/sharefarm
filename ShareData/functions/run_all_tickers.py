#!/usr/bin/env python3
"""
Run all ticker retrieval scripts to update ticker lists for all exchanges.
This script will execute all the individual ticker getter scripts and generate the text files 
needed for stock data processing.
"""

import subprocess
import sys
import os
from pathlib import Path

def run_script(script_name):
    """Run a Python script and return success status"""
    try:
        print(f"[INFO] Running {script_name}...")
        result = subprocess.run([sys.executable, script_name], 
                              capture_output=True, 
                              text=True, 
                              cwd=Path(__file__).parent)
        
        if result.returncode == 0:
            print(f"[SUCCESS] {script_name} completed successfully")
            if result.stdout.strip():
                print(f"Output: {result.stdout.strip()}")
            return True
        else:
            print(f"[ERROR] {script_name} failed with exit code {result.returncode}")
            if result.stderr.strip():
                print(f"Error: {result.stderr.strip()}")
            return False
            
    except Exception as e:
        print(f"[ERROR] Failed to run {script_name}: {e}")
        return False

def main():
    """Run all ticker getter scripts"""
    print("=" * 60)
    print("TICKER DATA UPDATE - RUNNING ALL EXCHANGES")
    print("=" * 60)
    
    # List of ticker scripts to run
    scripts = [
        'getASXTickers.py',
        'getNASDAQTickers.py', 
        'getNYSETickers.py',
        'getNZXTickers.py'
    ]
    
    successful = 0
    failed = 0
    
    for script in scripts:
        script_path = Path(__file__).parent / script
        if script_path.exists():
            if run_script(script):
                successful += 1
            else:
                failed += 1
        else:
            print(f"[WARNING] Script {script} not found, skipping...")
            failed += 1
        print("-" * 40)
    
    # Summary
    print("=" * 60)
    print("TICKER UPDATE SUMMARY")
    print("=" * 60)
    print(f"[SUCCESS] Scripts completed successfully: {successful}")
    print(f"[FAILED] Scripts failed: {failed}")
    print(f"[TOTAL] Scripts processed: {successful + failed}")
    
    if failed == 0:
        print("[INFO] All ticker data updated successfully!")
        return 0
    else:
        print("[WARNING] Some scripts failed. Check the output above for details.")
        return 1

if __name__ == "__main__":
    sys.exit(main())