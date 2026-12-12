#!/usr/bin/env python3
"""Exercise NSH layout changes using the same private display as the GUI suite."""
import os

from gui import main

if __name__ == "__main__":
    os.environ["SURFACE_SIZING_ONLY"] = "1"
    main()
