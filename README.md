# Yalidine Pricing Importer

A simple, efficient WordPress plugin to fetch and export shipping rates from the **Yalidine Express API** for all 58 Algerian Wilayas.

## 🚀 Features

*   **Bulk Rate Fetching**: Automatically fetches shipping rates for all 58 Wilayas from your departure location.
*   **Batch Processing**: Optimized to fetch rates in batches (10 at a time) for speed and reliability.
*   **JSON Export**: One-click export of your rates in a standardized JSON format (`shipping_costs.json`) ready for use in other applications.
*   **Detailed Pricing**: Retrieves Home Delivery, Desk Delivery, Return Fees, and Zone information.
*   **Secure**: Uses WordPress Nonces for security.

## 📦 Installation

1.  Download the repository.
2.  Upload the `yalidine-pricing-importer` folder to your WordPress `wp-content/plugins/` directory.
3.  Activate the plugin through the **Plugins** menu in WordPress.

## 🛠️ Usage

1.  Navigate to **Yalidine Pricing** in your WordPress admin sidebar.
2.  Enter your **Yalidine API ID** and **API Token**.
3.  Select your **From Wilaya** (Origin).
4.  Click **Fetch All Rates**.
    *   The plugin will fetch rates in batches.
    *   Progress is shown via a progress bar.
5.  Once complete, the table will be populated with all rates.
6.  Click **Export JSON** to download the `shipping_costs.json` file.

## 📋 JSON Format

The exported JSON is formatted as follows:

```json
[
  {
    "stateId": "DZ-01",
    "stateName": "01 Adrar - أدرار",
    "active": true,
    "costs": {
      "home_delivery": 900,
      "office_delivery": 500
    },
    "cities": [
      {
        "id": 0,
        "name": "Adrar",
        "active": true,
        "costs": { ... }
      }
      ...
    ]
  }
  ...
]
```

## ⚠️ Disclaimer

This is an unofficial tool and is not affiliated with Yalidine Express. Please ensure you have valid API credentials.

## 📄 License

GPL-2.0+
