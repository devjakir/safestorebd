# Steadfast delivery charge — setup

Last updated: 22 December 2026

The delivery charge is worked out from the **total parcel weight** and the
**delivery zone**, using Steadfast's own price slabs (Regular, home delivery,
pickup Dhaka), measured on the steadfast.com.bd/pricing calculator on
22 Dec 2026 to 0.01 kg. Each kg step allows about 15% extra weight: the 2 kg
rate applies up to 2.31 kg, the 3 kg rate up to 3.46 kg.

```
total weight = Σ (product weight × quantity)
charge       = the row of the price table that weight falls in
```

## 1. Change a rate

WooCommerce → Settings → Shipping → **Delivery (Steadfast)** / Steadfast Courier.
Each row is "up to this many kg" with a price for Inside Dhaka, Sub-Dhaka and
Outside Dhaka. Edit the number, **Save changes**, then purge the LiteSpeed cache
so the Shipping page and product pages show it too. No code change is needed.

- Clear a row's weight to remove the row. Use the empty rows to add one.
- A row with an empty price is refused, so a slip never becomes free delivery.
- Above the last row (25.76 kg): ৳20 per started extra kg, ৳0 Inside Dhaka. Approximate from about 29 kg; confirm such orders by phone.
- 7.00, 14.00 and 20.00 kg cost one step more than the weights just above them. That is how Steadfast's calculator bills; the rows copy it.
- Do not replace the table with a per-kg formula: Steadfast is not linear.

Other settings on the same page: weight of products that have none (1 kg), the
"Bulk order" note (above 10 kg), and the 1% COD charge (**off**; the store pays it).

## 2. Change a product weight

Products → Edit → Product data → **Shipping → Weight (kg)**. Enter the *packed*
weight of one unit. For a variable product set it on the parent and leave the
variations empty; a weight on a variation overrides the parent (used for YIXING
N518: 1 pair 0.10 kg, 12 pair 0.55 kg).

A product with no weight counts as 1 kg and is listed in WooCommerce → Status →
Logs → `steadfast-shipping`.

## 3. Zones

Taken from the District and Thana / Upazila fields at checkout.

| Zone | Where |
|---|---|
| Inside Dhaka | Dhaka district, any city thana (also while no thana is picked yet) |
| Sub-Dhaka ("Dhaka Sub-urban") | Savar, Ashulia, Keraniganj, Dhamrai, Dohar, Nawabganj; all of Gazipur and Narayanganj |
| Outside Dhaka | every other district |

The method must be on in both WooCommerce shipping zones (Inside Dhaka and
Outside Dhaka), with Flat rate off in both.

**Rollback:** in both zones switch Flat rate on and Steadfast off. Site copy
switches back on its own.

## 4. Booking parcels

The order screen shows **Steadfast parcel: 2.40 kg · Outside Dhaka** (order meta
`_steadfast_weight_kg`, `_steadfast_zone`). Enter that weight on Steadfast.

## 5. Code map

| File | What it does |
|---|---|
| `inc/shipping-courier.php` | Starting price table (`safestorebd_courier_defaults()`), charge, weight and zone functions, site copy, order meta |
| `inc/class-safestorebd-shipping-courier.php` | The WooCommerce shipping method and its settings page |
| `inc/checkout-thana.php` | The Thana / Upazila field the zone reads |
| `js/landing-order.js` | The same charge, shown live on the landing pages |

For a promo, such as free delivery over ৳5,000, use the `safestorebd_courier_rate`
filter: rate arguments, zone (`inside` / `suburb` / `outside`), weight in kg, package.
