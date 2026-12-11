# Complete Code Audit Request + Existing DB Seeding & Warehouse C2 (`MASTER INVENTORY`) Seeding Plan

## Role & Objective for Claude
You are auditing my **Laravel / Worksuite PMS (`pms_badar`) Inventory & Product Master Revamp** implementation (last commit: `790500ea9e3f2a4819b56e8bba7159629e16fbc9`), which was implemented via Antigravity based on our previous plan, and helping me immediately execute today's ASAP task from my Team Lead.

**Target URL (Reference):** `https://betapms.badarexposolutions.cloud/account/products/create`  
**GitHub Commit (Private Repo):** `https://github.com/uziii-stack/pms_badar/commit/790500ea9e3f2a4819b56e8bba7159629e16fbc9`

### What I Need You to Do:
1. **Thoroughly Audit the Last Commit Code (Provided Below in Full):**
   - Verify whether the Inventory Revamp implementation is complete, bug-free, and production-ready before we run any seeding.
   - Identify every bug, broken JS/PHP wiring, missing controller logic (e.g., saving product attributes, updating new fields, variant generator UI/routes, misplaced code blocks), and any gaps between migrations, models, controllers, services, and Blade views.
   - Give exact fixes for every issue found.
2. **Clarify & Design Part 1 (Existing ~4,000 DB Products):**
   - Based on the Lead's exact messages below, explain clearly what needs to be done with the **already existing ~4,000 products** in the database (where new columns/attributes may be null or unmapped) so they work cleanly with the new inventory revamp features without breaking live data.
3. **Design & Build Part 2 (Warehouse `C2` / `11B-C2` — `MASTER INVENTORY` Sheet Seeding):**
   - Analyze the complete `MASTER INVENTORY` sheet data from `QAZAFFI INVENTORY MAIN , SAQIB TOOLS.xlsx` (full 172-row table included below).
   - Design the optimal **Category / Sub-Category / Attribute / Template & Variant (vs Serial/Quantity)** structure so maximum dirty data is normalized properly into our new system without duplicate entries.
   - Provide a clean, idempotent, duplicate-safe **PHP / Laravel Seeder or Artisan Command** to seed `MASTER INVENTORY` into Warehouse `C2` (`11B-C2`), handling all dirty-data edge cases (repeated unit numbers like `1..8`, `1..4`, vendor/brand embedded in product names, duplicate item names across Sound/Light/SMD sections, missing categories, blank quantities, etc.).

---

## 1. Lead's Exact Instructions (Verbatim — Untouched Wording)

> **[9:37 am, 11/12/2026] uzair Ghufran frnds IUNC:**  
> Yar abdullah aj jo kaam kiya ha na tumne local ma saab se pehle jo already product pare hue hein unko seeding karo new features k ander matlab jo new feature banaye hein inventory ka unko ander in products ko dalo

> **[9:39 am, 11/12/2026] uzair Ghufran frnds IUNC:**  
> Baaqi mein tumhe 1 dosri inventory matlab c2 k products ki list deraha hun tum variation aur chezein set karo isme php script banakr data ko system mein set karo koi entry double na ho saab hamara system har dirty inventory ko handle karna janta ho to isko dekh bhi lenge hum live janay se pehle

> **[9:40 am, 11/12/2026] uzair Ghufran frnds IUNC:**  
> *(Forwarded file: `QAZAFFI INVENTORY MAIN , SAQIB TOOLS.xlsx` — 42 kB)*  
> Is file ma sa sirf aur sirf master product wala page jo ha usko dalna ha apne new inventory system ma warehouse ha c2

---

## 2. Developer's Understanding, Verbal Lead Instructions & Open Question (Verbatim — Untouched Wording)

> mujnheee recently lead ne ek task deya tha wo meen impleemen tkreleay tha means and lead en khd abhi usko aporrved nhi kra hi ki wo theke hua hi ya nhi and abhi new task aya hi ek wo aj ka asap krna hi so pehlee ye dkeho ki recent task tha kia OK
>
> and mein tmhein every details de raha hu files ki jo mene work krien thien lastt, os uska ek md banatein claude ki kehnee pr hi ye saraa kaam antigravity se krwaya tha but antigravity ki abb limit reached hu chukein us se kxh nhi hu sktaa soo mein every detaield that i works iksoo ek thorughllyy claude se check krwaloun takein aj ki task pr quiklyyy move kr sakoun ok aj ka task bhi de detaa hu , lead se verbally baat hui he said hamein bascially krne ye hi ki tmen jo bhi system banaay hina us mien ye wala data seed krwayon apne atteibutes and varaition ko is banaooa ki ye wala data zydaa se zydaa variations mein seed krein ok, abb mere advice sunoo hmne jo system banaya hina us mein attributes create hur ehin and map hujatein hi tww is trha se ye excel sheet mein proper data ahi ek C2 ka lead said hamein like master sheet hi bottom pr wo walyy data mein check kroo likha hi JBL mian speaker abb ye inhonee name mein hi sbb kxh likh dey hi ok soo isko proepr inki attibutes emin krna hi ok
>
> soo lead said ki php script banaoo then is file data ko db mein seed krwaoo ek cheez jo mujhee unclear hi ki bhai db mein already 4k records hi soo woo bhi attrbutes se map nhi us pr null hungee so uskoo bhi krna hi msgs mien kia likha hi ?

---

## 3. Excel File Data: `QAZAFFI INVENTORY MAIN , SAQIB TOOLS.xlsx` (Sheet: `MASTER INVENTORY` ONLY)

- **Header in Sheet:** `BADAR EXPO SOLUTION` | Warehouse Code: `11B-C2` (Target Warehouse: `C2`)
- **All Sheets in Workbook (for awareness only — ONLY `MASTER INVENTORY` is to be seeded):**  
  `MASTER INVENTORY`, `Sheet1`, `Sheet2`, `INVENTRY FOR SMD`, `PAF MESUEM`, `JAVED NIHARI`, `SMD 12 SEP EVENT QAZAFFI`, `SOUND 12 SEP EVENT QAZAFFI`, `GATE PASS JAVED NIHARI SMD`, `GATE PASS JAVED NIHARI SOUND`
- **Total Data Rows in `MASTER INVENTORY`:** `172` rows across 3 sections:
  - `SOUND INVENTORY`: `73` rows (`26` rows with `Quantity = 1`, `47` rows with blank Quantity; Sheet footer shows `TOTAL QUANTITY = 26`)
  - `LIGHT INVENTORY`: `50` rows (all `50` rows have blank Quantity; Sheet footer shows `TOTAL QUANTITY = 0`)
  - `SMD INVENTORY`: `49` rows (all `49` rows have blank Quantity; Sheet footer shows `TOTAL QUANTITY = 0`)

### Dirty Data & Edge Cases Detected in `MASTER INVENTORY`:
1. **Individual unit numbers + brand + type + vendor stuffed into `Equipment / Item Name` (Excel rows 8–33, 26 rows = 5 groups):**
   - `Line Array Speaker 1..8 (Audio Inn by Qazzafi)` — Qty `1` each, Remarks on row 8: `total 8 hai`
   - `Subwoofer Speaker 1..2 (Audio Inn by Qazzafi)` — Qty `1` each, Remarks on row 16: `total 2 hai`
   - `4 Acoustic Monitor Speaker 1..8 (Audio Inn by Qazzafi)` — Qty `1` each, Remarks on row 18: `total 8 hai` (S. No. skips `16`, rows 24–25 have blank S. No.)
   - `JBL Monitor Speaker 1..4 (Audio Inn by Qazzafi)` — Qty `1` each, Remarks on row 26: `total 4 hai` (blank S. No.)
   - `JBL Main Speaker 1..4 (Audio Inn by Qazzafi)` — Qty `1` each, Remarks on row 30: `total 4 hai` (all 4 rows have duplicate S. No. `3`)
2. **Exact Duplicate `Equipment / Item Name` Across Sections (will clash with `unique(company_id, name)` if inserted raw!):**
   - `Cable Reel` → appears in `SOUND INVENTORY` (`Cabling`) & `LIGHT INVENTORY` (`Cabling`)
   - `Power Distribution Box` → appears in `SOUND INVENTORY` (`Power`), `LIGHT INVENTORY` (`Power`), & `SMD INVENTORY` (`Power`)
   - `Power Extension Cable` → appears in `SOUND INVENTORY` (`Power`), `LIGHT INVENTORY` (`Cabling`), & `SMD INVENTORY` (`Power`)
   - `Safety Cable` → appears in `LIGHT INVENTORY` (`Rigging`) & `SMD INVENTORY` (`Structure`)
3. **Missing `Category` Values:**
   - Excel rows 38–41 (`Front Fill Speaker`, `Stage Monitor / Wedge`, `Drum Fill Speaker`, `Side Fill Speaker`) have blank `Category` (belong under `SOUND INVENTORY` → `PA System`).
4. **Blank `Quantity`:**
   - `146` out of `172` rows have empty `Quantity` (master catalog entries with 0 stock currently).
5. **Overlapping Category Names Across Sections:**
   - `Accessories`, `Cabling`, `Control`, `Power`, `Processing`, `Rigging`, `Stands` repeat across Sound, Light, and SMD sections.

### Complete 172-Row Dump of `MASTER INVENTORY` Sheet:

| Excel Row | Section | S. No. | Category | Equipment / Item Name | Quantity | Remarks / Condition |
|---|---|---|---|---|---|---|
| 8 | SOUND INVENTORY | 1 | PA System | Line Array Speaker 1 (Audio Inn by Qazzafi) | 1 | total 8 hai |
| 9 | SOUND INVENTORY | 2 | PA System | Line Array Speaker 2 (Audio Inn by Qazzafi) | 1 |  |
| 10 | SOUND INVENTORY | 3 | PA System | Line Array Speaker 3 (Audio Inn by Qazzafi) | 1 |  |
| 11 | SOUND INVENTORY | 4 | PA System | Line Array Speaker 4 (Audio Inn by Qazzafi) | 1 |  |
| 12 | SOUND INVENTORY | 5 | PA System | Line Array Speaker 5 (Audio Inn by Qazzafi) | 1 |  |
| 13 | SOUND INVENTORY | 6 | PA System | Line Array Speaker 6 (Audio Inn by Qazzafi) | 1 |  |
| 14 | SOUND INVENTORY | 7 | PA System | Line Array Speaker 7 (Audio Inn by Qazzafi) | 1 |  |
| 15 | SOUND INVENTORY | 8 | PA System | Line Array Speaker 8 (Audio Inn by Qazzafi) | 1 |  |
| 16 | SOUND INVENTORY | 9 | PA System | Subwoofer Speaker 1 (Audio Inn by Qazzafi) | 1 | total 2 hai |
| 17 | SOUND INVENTORY | 10 | PA System | Subwoofer Speaker 2 (Audio Inn by Qazzafi) | 1 |  |
| 18 | SOUND INVENTORY | 11 | PA System | 4 Acoustic Monitor Speaker 1 (Audio Inn by Qazzafi) | 1 | total 8 hai |
| 19 | SOUND INVENTORY | 12 | PA System | 4 Acoustic Monitor Speaker 2 (Audio Inn by Qazzafi) | 1 |  |
| 20 | SOUND INVENTORY | 13 | PA System | 4 Acoustic Monitor Speaker 3 (Audio Inn by Qazzafi) | 1 |  |
| 21 | SOUND INVENTORY | 14 | PA System | 4 Acoustic Monitor Speaker 4 (Audio Inn by Qazzafi) | 1 |  |
| 22 | SOUND INVENTORY | 15 | PA System | 4 Acoustic Monitor Speaker 5 (Audio Inn by Qazzafi) | 1 |  |
| 23 | SOUND INVENTORY | 17 | PA System | 4 Acoustic Monitor Speaker 6 (Audio Inn by Qazzafi) | 1 |  |
| 24 | SOUND INVENTORY |  | PA System | 4 Acoustic Monitor Speaker 7 (Audio Inn by Qazzafi) | 1 |  |
| 25 | SOUND INVENTORY |  | PA System | 4 Acoustic Monitor Speaker 8 (Audio Inn by Qazzafi) | 1 |  |
| 26 | SOUND INVENTORY |  | PA System | JBL Monitor Speaker 1 (Audio Inn by Qazzafi) | 1 | total 4 hai |
| 27 | SOUND INVENTORY |  | PA System | JBL Monitor Speaker 2 (Audio Inn by Qazzafi) | 1 |  |
| 28 | SOUND INVENTORY |  | PA System | JBL Monitor Speaker 3 (Audio Inn by Qazzafi) | 1 |  |
| 29 | SOUND INVENTORY |  | PA System | JBL Monitor Speaker 4 (Audio Inn by Qazzafi) | 1 |  |
| 30 | SOUND INVENTORY | 3 | PA System | JBL Main Speaker 1 (Audio Inn by Qazzafi) | 1 | total 4 hai |
| 31 | SOUND INVENTORY | 3 | PA System | JBL Main Speaker 2 (Audio Inn by Qazzafi) | 1 |  |
| 32 | SOUND INVENTORY | 3 | PA System | JBL Main Speaker 3 (Audio Inn by Qazzafi) | 1 |  |
| 33 | SOUND INVENTORY | 3 | PA System | JBL Main Speaker 4 (Audio Inn by Qazzafi) | 1 |  |
| 38 | SOUND INVENTORY | 4 |  | Front Fill Speaker |  |  |
| 39 | SOUND INVENTORY | 5 |  | Stage Monitor / Wedge |  |  |
| 40 | SOUND INVENTORY | 6 |  | Drum Fill Speaker |  |  |
| 41 | SOUND INVENTORY | 7 |  | Side Fill Speaker |  |  |
| 42 | SOUND INVENTORY | 8 | Amplification | Power Amplifier |  |  |
| 43 | SOUND INVENTORY | 9 | Processing | DSP / Speaker Processor |  |  |
| 44 | SOUND INVENTORY | 10 | Processing | System Controller |  |  |
| 45 | SOUND INVENTORY | 11 | Audio Mixer | Digital Mixing Console |  |  |
| 46 | SOUND INVENTORY | 12 | Audio Mixer | Analog Mixing Console |  |  |
| 47 | SOUND INVENTORY | 13 | Audio Mixer | Digital Stage Box |  |  |
| 48 | SOUND INVENTORY | 14 | Audio Mixer | Analog Stage Box / Snake |  |  |
| 49 | SOUND INVENTORY | 15 | Audio Mixer | Audio Splitter |  |  |
| 50 | SOUND INVENTORY | 16 | Microphones | Wireless Handheld Microphone |  |  |
| 51 | SOUND INVENTORY | 17 | Microphones | Wireless Headset Microphone |  |  |
| 52 | SOUND INVENTORY | 18 | Microphones | Wireless Lavalier Microphone |  |  |
| 53 | SOUND INVENTORY | 19 | Microphones | Wired Vocal Microphone |  |  |
| 54 | SOUND INVENTORY | 20 | Microphones | Wired Instrument Microphone |  |  |
| 55 | SOUND INVENTORY | 21 | Microphones | Podium / Gooseneck Microphone |  |  |
| 56 | SOUND INVENTORY | 22 | Microphones | Boundary / Conference Microphone |  |  |
| 57 | SOUND INVENTORY | 23 | Microphones | Drum Microphone Set |  |  |
| 58 | SOUND INVENTORY | 24 | DI / Audio | DI Box - Active |  |  |
| 59 | SOUND INVENTORY | 25 | DI / Audio | DI Box - Passive |  |  |
| 60 | SOUND INVENTORY | 26 | Playback | Media / Playback Player |  |  |
| 61 | SOUND INVENTORY | 27 | Playback | Laptop / Playback Computer |  |  |
| 62 | SOUND INVENTORY | 28 | Monitoring | In-Ear Monitor System |  |  |
| 63 | SOUND INVENTORY | 29 | Monitoring | Wireless IEM Transmitter |  |  |
| 64 | SOUND INVENTORY | 30 | Monitoring | Wireless IEM Receiver |  |  |
| 65 | SOUND INVENTORY | 31 | Communication | Stage Intercom / Talkback System |  |  |
| 66 | SOUND INVENTORY | 32 | Stands | Microphone Stand - Boom |  |  |
| 67 | SOUND INVENTORY | 33 | Stands | Microphone Stand - Straight |  |  |
| 68 | SOUND INVENTORY | 34 | Stands | Speaker Stand / Tripod |  |  |
| 69 | SOUND INVENTORY | 35 | Stands | Speaker Pole / Distance Rod |  |  |
| 70 | SOUND INVENTORY | 36 | Rigging | Speaker Rigging Frame / Hardware |  |  |
| 71 | SOUND INVENTORY | 37 | Cabling | XLR Microphone Cable |  |  |
| 72 | SOUND INVENTORY | 38 | Cabling | Speaker Cable |  |  |
| 73 | SOUND INVENTORY | 39 | Cabling | Multicore / Snake Cable |  |  |
| 74 | SOUND INVENTORY | 40 | Cabling | AES / Digital Audio Cable |  |  |
| 75 | SOUND INVENTORY | 41 | Cabling | Patch Cable |  |  |
| 76 | SOUND INVENTORY | 42 | Cabling | Cable Reel |  |  |
| 77 | SOUND INVENTORY | 43 | Power | Power Distribution Box |  |  |
| 78 | SOUND INVENTORY | 44 | Power | Power Extension Cable |  |  |
| 79 | SOUND INVENTORY | 45 | Accessories | Flight Case / Rack Case |  |  |
| 80 | SOUND INVENTORY | 46 | Accessories | Microphone Clip |  |  |
| 81 | SOUND INVENTORY | 47 | Accessories | DI Box Accessories |  |  |
| 82 | SOUND INVENTORY | 48 | Accessories | Spare Connectors / Adapters |  |  |
| 83 | SOUND INVENTORY | 49 | Accessories | Cable Ramp / Cable Protector |  |  |
| 84 | SOUND INVENTORY | 50 | Accessories | Gaffer Tape / Marking Tape |  |  |
| 89 | LIGHT INVENTORY | 1 | Moving Lights | Moving Head Beam |  |  |
| 90 | LIGHT INVENTORY | 2 | Moving Lights | Moving Head Spot |  |  |
| 91 | LIGHT INVENTORY | 3 | Moving Lights | Moving Head Wash |  |  |
| 92 | LIGHT INVENTORY | 4 | Moving Lights | Moving Head Hybrid |  |  |
| 93 | LIGHT INVENTORY | 5 | Moving Lights | LED Moving Head |  |  |
| 94 | LIGHT INVENTORY | 6 | LED Fixtures | LED PAR |  |  |
| 95 | LIGHT INVENTORY | 7 | LED Fixtures | LED Bar / Batten |  |  |
| 96 | LIGHT INVENTORY | 8 | LED Fixtures | Pixel Bar |  |  |
| 97 | LIGHT INVENTORY | 9 | LED Fixtures | LED Profile / Ellipsoidal |  |  |
| 98 | LIGHT INVENTORY | 10 | LED Fixtures | LED Fresnel |  |  |
| 99 | LIGHT INVENTORY | 11 | Conventional | Fresnel Light |  |  |
| 100 | LIGHT INVENTORY | 12 | Conventional | Follow Spot |  |  |
| 101 | LIGHT INVENTORY | 13 | Conventional | Profile / Ellipsoidal Spotlight |  |  |
| 102 | LIGHT INVENTORY | 14 | Effects | Blinder / Audience Blinder |  |  |
| 103 | LIGHT INVENTORY | 15 | Effects | Strobe Light |  |  |
| 104 | LIGHT INVENTORY | 16 | Effects | Hazer Machine |  |  |
| 105 | LIGHT INVENTORY | 17 | Effects | Fog Machine |  |  |
| 106 | LIGHT INVENTORY | 18 | Effects | Confetti / Effect Lighting Fixture |  |  |
| 107 | LIGHT INVENTORY | 19 | Control | Lighting Console |  |  |
| 108 | LIGHT INVENTORY | 20 | Control | Backup Lighting Console |  |  |
| 109 | LIGHT INVENTORY | 21 | Control | DMX Controller |  |  |
| 110 | LIGHT INVENTORY | 22 | Control | DMX Interface / Node |  |  |
| 111 | LIGHT INVENTORY | 23 | Control | DMX Splitter / Booster |  |  |
| 112 | LIGHT INVENTORY | 24 | Control | Wireless DMX System |  |  |
| 113 | LIGHT INVENTORY | 25 | Control | DMX Terminator |  |  |
| 114 | LIGHT INVENTORY | 26 | Rigging | Lighting Truss - Straight |  |  |
| 115 | LIGHT INVENTORY | 27 | Rigging | Lighting Truss - Corner |  |  |
| 116 | LIGHT INVENTORY | 28 | Rigging | Truss Base / Tower |  |  |
| 117 | LIGHT INVENTORY | 29 | Rigging | Motor / Hoist |  |  |
| 118 | LIGHT INVENTORY | 30 | Rigging | Coupler / Clamp |  |  |
| 119 | LIGHT INVENTORY | 31 | Rigging | Safety Cable |  |  |
| 120 | LIGHT INVENTORY | 32 | Rigging | Half Coupler |  |  |
| 121 | LIGHT INVENTORY | 33 | Stands | Lighting Stand |  |  |
| 122 | LIGHT INVENTORY | 34 | Stands | Heavy Duty Lighting Stand |  |  |
| 123 | LIGHT INVENTORY | 35 | Stands | Follow Spot Stand |  |  |
| 124 | LIGHT INVENTORY | 36 | Cabling | DMX Cable |  |  |
| 125 | LIGHT INVENTORY | 37 | Cabling | Power Cable |  |  |
| 126 | LIGHT INVENTORY | 38 | Cabling | Power Extension Cable |  |  |
| 127 | LIGHT INVENTORY | 39 | Cabling | Power Link Cable |  |  |
| 128 | LIGHT INVENTORY | 40 | Cabling | Cable Reel |  |  |
| 129 | LIGHT INVENTORY | 41 | Power | Power Distribution Box |  |  |
| 130 | LIGHT INVENTORY | 42 | Power | Dimmer Pack |  |  |
| 131 | LIGHT INVENTORY | 43 | Power | Power Sequencer |  |  |
| 132 | LIGHT INVENTORY | 44 | Accessories | Gel / Filter Frame |  |  |
| 133 | LIGHT INVENTORY | 45 | Accessories | Barn Door |  |  |
| 134 | LIGHT INVENTORY | 46 | Accessories | Gobo Holder |  |  |
| 135 | LIGHT INVENTORY | 47 | Accessories | Gobo Set |  |  |
| 136 | LIGHT INVENTORY | 48 | Accessories | Flight Case |  |  |
| 137 | LIGHT INVENTORY | 49 | Accessories | Clamp / Mounting Hardware |  |  |
| 138 | LIGHT INVENTORY | 50 | Accessories | Blackout / Lighting Accessories |  |  |
| 143 | SMD INVENTORY | 1 | LED Screen | Indoor LED Panel |  |  |
| 144 | SMD INVENTORY | 2 | LED Screen | Outdoor LED Panel |  |  |
| 145 | SMD INVENTORY | 3 | LED Screen | Curved LED Panel |  |  |
| 146 | SMD INVENTORY | 4 | LED Screen | Transparent LED Panel |  |  |
| 147 | SMD INVENTORY | 5 | LED Screen | LED Floor Panel |  |  |
| 148 | SMD INVENTORY | 6 | LED Screen | LED Banner / Mesh Panel |  |  |
| 149 | SMD INVENTORY | 7 | LED Screen | LED Screen Module |  |  |
| 150 | SMD INVENTORY | 8 | Processing | LED Video Processor |  |  |
| 151 | SMD INVENTORY | 9 | Processing | LED Video Scaler |  |  |
| 152 | SMD INVENTORY | 10 | Processing | LED Video Controller |  |  |
| 153 | SMD INVENTORY | 11 | Processing | Video Switcher |  |  |
| 154 | SMD INVENTORY | 12 | Processing | Seamless Switcher |  |  |
| 155 | SMD INVENTORY | 13 | Processing | Image Splitter / Distribution Unit |  |  |
| 156 | SMD INVENTORY | 14 | Sending | LED Sending Card |  |  |
| 157 | SMD INVENTORY | 15 | Sending | Sending Box / Sender |  |  |
| 158 | SMD INVENTORY | 16 | Receiving | LED Receiving Card |  |  |
| 159 | SMD INVENTORY | 17 | Receiving | Receiving Box |  |  |
| 160 | SMD INVENTORY | 18 | Control | LED Control System |  |  |
| 161 | SMD INVENTORY | 19 | Control | Control Laptop / Computer |  |  |
| 162 | SMD INVENTORY | 20 | Control | Backup Control System |  |  |
| 163 | SMD INVENTORY | 21 | Signal | HDMI Cable |  |  |
| 164 | SMD INVENTORY | 22 | Signal | SDI Cable |  |  |
| 165 | SMD INVENTORY | 23 | Signal | DVI Cable |  |  |
| 166 | SMD INVENTORY | 24 | Signal | DisplayPort Cable |  |  |
| 167 | SMD INVENTORY | 25 | Signal | CAT6 / Data Cable |  |  |
| 168 | SMD INVENTORY | 26 | Signal | Fiber Optic Signal Cable |  |  |
| 169 | SMD INVENTORY | 27 | Signal | Signal Converter / Extender |  |  |
| 170 | SMD INVENTORY | 28 | Power | LED Power Supply |  |  |
| 171 | SMD INVENTORY | 29 | Power | Power Distribution Box |  |  |
| 172 | SMD INVENTORY | 30 | Power | Power Cable / Link Cable |  |  |
| 173 | SMD INVENTORY | 31 | Power | Power Extension Cable |  |  |
| 174 | SMD INVENTORY | 32 | Power | Power Connector / Link |  |  |
| 175 | SMD INVENTORY | 33 | Structure | Ground Support Structure |  |  |
| 176 | SMD INVENTORY | 34 | Structure | LED Hanging Frame |  |  |
| 177 | SMD INVENTORY | 35 | Structure | Stacking Base / Support |  |  |
| 178 | SMD INVENTORY | 36 | Structure | LED Screen Truss |  |  |
| 179 | SMD INVENTORY | 37 | Structure | Rigging Clamp / Hardware |  |  |
| 180 | SMD INVENTORY | 38 | Structure | Safety Cable |  |  |
| 181 | SMD INVENTORY | 39 | Accessories | LED Panel Flight Case |  |  |
| 182 | SMD INVENTORY | 40 | Accessories | LED Module Spare |  |  |
| 183 | SMD INVENTORY | 41 | Accessories | Spare Power Supply |  |  |
| 184 | SMD INVENTORY | 42 | Accessories | Spare Receiving Card |  |  |
| 185 | SMD INVENTORY | 43 | Accessories | Spare Data Cable |  |  |
| 186 | SMD INVENTORY | 44 | Accessories | Spare Signal Adapter |  |  |
| 187 | SMD INVENTORY | 45 | Accessories | LED Panel Repair Tools |  |  |
| 188 | SMD INVENTORY | 46 | Accessories | LED Module Mask / Spare Parts |  |  |
| 189 | SMD INVENTORY | 47 | Accessories | Pixel / Cabinet Service Accessories |  |  |
| 190 | SMD INVENTORY | 48 | Testing | LED Screen Test Card / Tester |  |  |
| 191 | SMD INVENTORY | 49 | Testing | Signal / Cable Tester |  |  |

---

## 4. Last Commit Files & Complete Code (`790500ea9e3f2a4819b56e8bba7159629e16fbc9`)

### A. Newly Created Migrations (7 Files)
*(Note: Full migration PHP bodies were not pasted yet; ask if you need their exact `Schema::create`/`Schema::table` contents.)*
1. `Modules/Inventory/Database/Migrations/2026_12_09_000001_add_revamp_toggles_to_inventory_settings_table.php`
2. `Modules/Inventory/Database/Migrations/2026_12_09_000002_add_manage_product_attributes_permission.php`
3. `Modules/Inventory/Database/Migrations/2026_12_09_000003_create_product_attributes_tables.php`
4. `Modules/Inventory/Database/Migrations/2026_12_09_000004_add_item_type_and_purchase_price_to_products.php`
5. `Modules/Inventory/Database/Migrations/2026_12_09_000005_add_variants_to_products_table.php`
6. `Modules/Inventory/Database/Migrations/2026_12_09_000006_enable_decimal_quantities.php`
7. `Modules/Inventory/Database/Migrations/2026_12_09_000007_create_uom_conversions_tables.php`

---

### B. Newly Created Files (11 Files — Complete Code)

#### 1. `Modules/Inventory/Http/Controllers/InventorySettingController.php`
```php
<?php

namespace Modules\Inventory\Http\Controllers;

use App\Helper\Reply;
use App\Http\Controllers\AccountBaseController;
use Illuminate\Http\Request;
use Modules\Inventory\Entities\InventorySetting;

class InventorySettingController extends AccountBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Inventory Settings';
    }

    public function index()
    {
        abort_403(!in_array('admin', user_roles()) && user()->permission('manage_inventory_products') == 'none');

        $this->settings = InventorySetting::getForCompany(company()->id);

        return view('inventory::settings.index', $this->data);
    }

    public function update(Request $request)
    {
        abort_403(!in_array('admin', user_roles()) && user()->permission('manage_inventory_products') == 'none');

        $settings = InventorySetting::getForCompany(company()->id);
        $settings->enable_product_variants = $request->boolean('enable_product_variants');
        $settings->enable_category_attributes = $request->boolean('enable_category_attributes');
        $settings->enable_uom_conversions = $request->boolean('enable_uom_conversions');
        $settings->enable_decimal_quantities = $request->boolean('enable_decimal_quantities');
        $settings->save();

        return Reply::success(__('messages.updateSuccess'));
    }
}
```

#### 2. `Modules/Inventory/Http/Controllers/ProductAttributeController.php`
```php
<?php

namespace Modules\Inventory\Http\Controllers;

use App\Helper\Reply;
use App\Http\Controllers\AccountBaseController;
use App\Models\ProductAttribute;
use App\Models\ProductAttributeValue;
use App\Models\ProductCategory;
use App\Models\ProductCategoryAttribute;
use App\Models\ProductSubCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Inventory\Entities\InventorySetting;
use Modules\Inventory\Services\ProductAttributeDuplicateService;

class ProductAttributeController extends AccountBaseController
{
    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'Product Attributes';
    }

    protected function authorizeAttributes(): void
    {
        abort_403(!InventorySetting::isFeatureEnabled('enable_category_attributes'));
        abort_403(!in_array('admin', user_roles()) && user()->permission('manage_product_attributes') == 'none');
    }

    public function index()
    {
        $this->authorizeAttributes();

        $this->attributes = ProductAttribute::with(['values', 'categoryMappings.category', 'categoryMappings.subCategory'])
            ->where('company_id', company()->id)
            ->orderBy('name')
            ->get();

        $this->categories = ProductCategory::where('company_id', company()->id)->orderBy('category_name')->get();
        $this->subCategories = ProductSubCategory::where('company_id', company()->id)->orderBy('category_name')->get();

        return view('inventory::attributes.index', $this->data);
    }

    public function store(Request $request)
    {
        $this->authorizeAttributes();

        $request->validate([
            'name' => 'required|string|max:191',
        ]);

        if ($dup = ProductAttributeDuplicateService::findDuplicateAttribute($request->name, company()->id)) {
            return Reply::error("Duplicate or similar attribute already exists: '{$dup->name}'.");
        }

        $attr = ProductAttribute::create([
            'company_id' => company()->id,
            'name' => trim($request->name),
            'slug' => Str::slug($request->name),
            'is_active' => true,
        ]);

        return Reply::successWithData(__('messages.recordSaved'), ['attribute' => $attr]);
    }

    public function toggleActive($id)
    {
        $this->authorizeAttributes();

        $attr = ProductAttribute::where('company_id', company()->id)->findOrFail($id);
        $attr->is_active = !$attr->is_active;
        $attr->save();

        return Reply::success(__('messages.updateSuccess'));
    }

    public function destroy($id)
    {
        $this->authorizeAttributes();

        $attr = ProductAttribute::where('company_id', company()->id)->findOrFail($id);
        if ($attr->isInUse()) {
            return Reply::error('Cannot delete attribute because it is mapped to one or more categories.');
        }

        $attr->delete();

        return Reply::success(__('messages.deleteSuccess'));
    }

    public function storeValue(Request $request, $attributeId)
    {
        $this->authorizeAttributes();

        $attr = ProductAttribute::where('company_id', company()->id)->findOrFail($attributeId);

        $request->validate([
            'value' => 'required|string|max:191',
            'code' => 'nullable|string|max:30',
        ]);

        if ($dup = ProductAttributeDuplicateService::findDuplicateValue($attr->id, $request->value)) {
            return Reply::error("Duplicate value already exists: '{$dup->value}'.");
        }

        $val = ProductAttributeValue::create([
            'attribute_id' => $attr->id,
            'value' => trim($request->value),
            'code' => $request->code ? strtoupper(trim($request->code)) : null,
            'sort_order' => (int) ($request->sort_order ?? 0),
            'is_active' => true,
        ]);

        return Reply::successWithData(__('messages.recordSaved'), ['value' => $val]);
    }

    public function mapCategory(Request $request)
    {
        $this->authorizeAttributes();

        $request->validate([
            'category_id' => 'required|integer|exists:product_category,id',
            'sub_category_id' => 'nullable|integer|exists:product_sub_category,id',
            'attribute_id' => 'required|integer|exists:product_attributes,id',
        ]);

        ProductCategoryAttribute::firstOrCreate([
            'company_id' => company()->id,
            'category_id' => $request->category_id,
            'sub_category_id' => $request->sub_category_id ?: null,
            'attribute_id' => $request->attribute_id,
        ], [
            'is_required' => $request->boolean('is_required'),
            'sort_order' => (int) ($request->sort_order ?? 0),
        ]);

        return Reply::success(__('messages.recordSaved'));
    }

    public function byCategory(Request $request)
    {
        if (!InventorySetting::isFeatureEnabled('enable_category_attributes')) {
            return Reply::dataOnly(['status' => 'success', 'attributes' => []]);
        }

        $categoryId = $request->category_id;
        $subCategoryId = $request->sub_category_id;

        if (!$categoryId) {
            return Reply::dataOnly(['status' => 'success', 'attributes' => []]);
        }

        $mappings = ProductCategoryAttribute::with(['attribute.values' => function ($q) {
                $q->where('is_active', true)->orderBy('sort_order')->orderBy('value');
            }])
            ->where('company_id', company()->id)
            ->where('category_id', $categoryId)
            ->where(function ($q) use ($subCategoryId) {
                $q->whereNull('sub_category_id');
                if ($subCategoryId) {
                    $q->orWhere('sub_category_id', $subCategoryId);
                }
            })
            ->get();

        $attributes = $mappings->pluck('attribute')->filter(fn($a) => $a && $a->is_active)->unique('id')->values();

        return Reply::dataOnly(['status' => 'success', 'attributes' => $attributes]);
    }
}
```

#### 3. `Modules/Inventory/Resources/views/attributes/index.blade.php`
```blade
@extends('layouts.app')

@section('content')
    <div class="content-wrapper">
        <div class="row mb-3">
            <div class="col-md-6">
                <div class="card bg-white border-0 b-shadow-4">
                    <div class="card-header bg-white border-0 p-20">
                        <h4 class="f-18 f-w-500 mb-0">Add Product Attribute</h4>
                    </div>
                    <div class="card-body p-20">
                        <x-form id="add-attribute-form" method="POST" class="ajax-form">
                            <div class="input-group">
                                <input type="text" name="name" class="form-control height-35 f-14" placeholder="e.g. Color, Size, Shade" required>
                                <div class="input-group-append">
                                    <x-forms.button-primary id="save-attribute-btn" icon="plus">@lang('app.add')</x-forms.button-primary>
                                </div>
                            </div>
                        </x-form>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="card bg-white border-0 b-shadow-4">
                    <div class="card-header bg-white border-0 p-20">
                        <h4 class="f-18 f-w-500 mb-0">Map Attribute to Category</h4>
                    </div>
                    <div class="card-body p-20">
                        <x-form id="map-attribute-form" method="POST" class="ajax-form">
                            <div class="row">
                                <div class="col-md-4">
                                    <select name="category_id" class="form-control select-picker" data-live-search="true" required>
                                        <option value="">Select Category</option>
                                        @foreach($categories as $cat)
                                            <option value="{{ $cat->id }}">{{ $cat->category_name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <select name="attribute_id" class="form-control select-picker" data-live-search="true" required>
                                        <option value="">Select Attribute</option>
                                        @foreach($attributes as $attr)
                                            <option value="{{ $attr->id }}">{{ $attr->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <x-forms.button-primary id="map-attribute-btn" icon="link">Map</x-forms.button-primary>
                                </div>
                            </div>
                        </x-form>
                    </div>
                </div>
            </div>
        </div>

        <div class="card bg-white border-0 b-shadow-4">
            <div class="card-header bg-white border-0 p-20">
                <h4 class="f-18 f-w-500 mb-0">Product Attributes & Values</h4>
            </div>
            <div class="card-body p-20">
                <table class="table table-bordered">
                    <thead>
                        <tr>
                            <th>Attribute</th>
                            <th>Values</th>
                            <th>Mapped Categories</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($attributes as $attr)
                            <tr>
                                <td>{{ $attr->name }}</td>
                                <td>
                                    @foreach($attr->values as $val)
                                        <span class="badge badge-secondary mr-1">{{ $val->value }}@if($val->code) ({{ $val->code }})@endif</span>
                                    @endforeach
                                    <div class="input-group input-group-sm mt-2" style="max-width: 280px;">
                                        <input type="text" class="form-control attr-val-input" data-id="{{ $attr->id }}" placeholder="Value (e.g. Red)">
                                        <input type="text" class="form-control attr-code-input" data-id="{{ $attr->id }}" placeholder="Code" style="max-width: 70px;">
                                        <div class="input-group-append">
                                            <button type="button" class="btn btn-primary btn-sm add-val-btn" data-id="{{ $attr->id }}">+ Value</button>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    @foreach($attr->categoryMappings as $map)
                                        <span class="badge badge-info">{{ $map->category->category_name ?? '-' }}</span>
                                    @endforeach
                                </td>
                                <td>{{ $attr->is_active ? 'Active' : 'Inactive' }}</td>
                                <td>
                                    <button type="button" class="btn btn-sm btn-outline-secondary toggle-attr-btn" data-id="{{ $attr->id }}">
                                        {{ $attr->is_active ? 'Deactivate' : 'Activate' }}
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger delete-attr-btn" data-id="{{ $attr->id }}">
                                        Delete
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center">No attributes defined yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $('#save-attribute-btn').click(function () {
            $.easyAjax({
                url: "{{ route('product-attributes.store') }}",
                container: '#add-attribute-form',
                type: "POST",
                blockUI: true,
                data: $('#add-attribute-form').serialize(),
                success: function (res) {
                    if (res.status === 'success') { window.location.reload(); }
                }
            });
        });

        $('#map-attribute-btn').click(function () {
            $.easyAjax({
                url: "{{ route('product-attributes.map_category') }}",
                container: '#map-attribute-form',
                type: "POST",
                blockUI: true,
                data: $('#map-attribute-form').serialize(),
                success: function (res) {
                    if (res.status === 'success') { window.location.reload(); }
                }
            });
        });

        $('.add-val-btn').click(function () {
            var id = $(this).data('id');
            var val = $('.attr-val-input[data-id="' + id + '"]').val();
            var code = $('.attr-code-input[data-id="' + id + '"]').val();
            $.easyAjax({
                url: "{{ url('account/product-attributes') }}/" + id + "/values",
                type: "POST",
                blockUI: true,
                data: { _token: "{{ csrf_token() }}", value: val, code: code },
                success: function (res) {
                    if (res.status === 'success') { window.location.reload(); }
                }
            });
        });

        $('.toggle-attr-btn').click(function () {
            var id = $(this).data('id');
            $.easyAjax({
                url: "{{ url('account/product-attributes') }}/" + id + "/toggle",
                type: "POST",
                blockUI: true,
                data: { _token: "{{ csrf_token() }}" },
                success: function (res) {
                    if (res.status === 'success') { window.location.reload(); }
                }
            });
        });

        $('.delete-attr-btn').click(function () {
            var id = $(this).data('id');
            $.easyAjax({
                url: "{{ url('account/product-attributes') }}/" + id,
                type: "DELETE",
                blockUI: true,
                data: { _token: "{{ csrf_token() }}" },
                success: function (res) {
                    if (res.status === 'success') { window.location.reload(); }
                }
            });
        });
    </script>
@endpush
```

#### 4. `Modules/Inventory/Resources/views/settings/index.blade.php`
```blade
@extends('layouts.app')

@section('content')
    <div class="content-wrapper">
        <div class="row">
            <div class="col-md-12">
                <x-form id="inventory-settings-form" method="POST" class="ajax-form">
                    <div class="card bg-white border-0 b-shadow-4">
                        <div class="card-header bg-white border-0 text-capitalize d-flex justify-content-between p-20">
                            <h4 class="f-18 f-w-500 mb-0">Inventory & Product Master Feature Toggles</h4>
                        </div>
                        <div class="card-body p-20">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <x-forms.checkbox
                                        fieldId="enable_category_attributes"
                                        fieldLabel="Enable Category-Driven Attributes"
                                        fieldName="enable_category_attributes"
                                        :checked="$settings->enable_category_attributes" />
                                </div>
                                <div class="col-md-6 mb-3">
                                    <x-forms.checkbox
                                        fieldId="enable_product_variants"
                                        fieldLabel="Enable Product Variants (Template & Variants)"
                                        fieldName="enable_product_variants"
                                        :checked="$settings->enable_product_variants" />
                                </div>
                                <div class="col-md-6 mb-3">
                                    <x-forms.checkbox
                                        fieldId="enable_decimal_quantities"
                                        fieldLabel="Enable Decimal Quantities"
                                        fieldName="enable_decimal_quantities"
                                        :checked="$settings->enable_decimal_quantities" />
                                </div>
                                <div class="col-md-6 mb-3">
                                    <x-forms.checkbox
                                        fieldId="enable_uom_conversions"
                                        fieldLabel="Enable UoM Conversions"
                                        fieldName="enable_uom_conversions"
                                        :checked="$settings->enable_uom_conversions" />
                                </div>
                            </div>
                        </div>
                        <div class="card-footer bg-white border-0 p-20">
                            <x-forms.button-primary id="save-inventory-settings" icon="check">
                                @lang('app.save')
                            </x-forms.button-primary>
                        </div>
                    </div>
                </x-form>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $('#save-inventory-settings').click(function () {
            $.easyAjax({
                url: "{{ route('inventory-settings.update') }}",
                container: '#inventory-settings-form',
                type: "POST",
                blockUI: true,
                data: $('#inventory-settings-form').serialize()
            });
        });
    </script>
@endpush
```

#### 5. `Modules/Inventory/Services/ProductAttributeDuplicateService.php`
```php
<?php

namespace Modules\Inventory\Services;

use App\Models\ProductAttribute;
use App\Models\ProductAttributeValue;

class ProductAttributeDuplicateService
{
    /**
     * Check if an attribute name is a case-insensitive or similar duplicate (e.g. Color vs Colour).
     */
    public static function findDuplicateAttribute(string $name, int $companyId, ?int $ignoreId = null): ?ProductAttribute
    {
        $normalized = self::normalize($name);

        $existing = ProductAttribute::where('company_id', $companyId)
            ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
            ->get();

        foreach ($existing as $attr) {
            if (self::normalize($attr->name) === $normalized) {
                return $attr;
            }
            if (levenshtein($normalized, self::normalize($attr->name)) <= 1 && strlen($normalized) >= 4) {
                return $attr;
            }
        }

        return null;
    }

    /**
     * Check if an attribute value is a case-insensitive or similar duplicate within the same attribute.
     */
    public static function findDuplicateValue(int $attributeId, string $value, ?int $ignoreId = null): ?ProductAttributeValue
    {
        $normalized = self::normalize($value);

        $existing = ProductAttributeValue::where('attribute_id', $attributeId)
            ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
            ->get();

        foreach ($existing as $val) {
            if (self::normalize($val->value) === $normalized) {
                return $val;
            }
        }

        return null;
    }

    protected static function normalize(string $text): string
    {
        return strtolower(preg_replace('/\s+/', ' ', trim($text)));
    }
}
```

#### 6. `Modules/Inventory/Services/ProductSkuService.php`
```php
<?php

namespace Modules\Inventory\Services;

use App\Models\Product;

class ProductSkuService
{
    public static function generate(int $companyId, string $prefix = 'PRD'): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $prefix)) ?: 'PRD';
        $nextNumber = (int) Product::where('company_id', $companyId)->max('id') + 1;

        do {
            $sku = sprintf('%s-%05d', $prefix, $nextNumber);
            $exists = Product::where('company_id', $companyId)->where('product_code', $sku)->exists();
            $nextNumber++;
        } while ($exists);

        return $sku;
    }
}
```

#### 7. `Modules/Inventory/Services/ProductVariantGeneratorService.php`
```php
<?php

namespace Modules\Inventory\Services;

use App\Models\Product;
use App\Models\ProductAttributeValue;
use Illuminate\Support\Facades\DB;

class ProductVariantGeneratorService
{
    /**
     * Generate cartesian variants for a template product.
     *
     * @param Product $template
     * @param array<int, array<int>> $attributeValueMap [attribute_id => [value_id, ...]]
     * @return array<int, Product> Newly created variants
     */
    public static function generate(Product $template, array $attributeValueMap): array
    {
        $combinations = self::cartesian($attributeValueMap);
        $created = [];

        DB::transaction(function () use ($template, $combinations, &$created) {
            if (!$template->is_template) {
                $template->is_template = true;
                $template->saveQuietly();
            }

            foreach ($combinations as $combo) {
                ksort($combo);
                $signature = collect($combo)->map(fn($valId, $attrId) => "{$attrId}:{$valId}")->implode('|');

                if (Product::where('parent_id', $template->id)->where('variant_signature', $signature)->exists()) {
                    continue;
                }

                $values = ProductAttributeValue::whereIn('id', array_values($combo))->get()->keyBy('id');
                $labelParts = [];
                $codeParts = [];
                foreach ($combo as $attrId => $valId) {
                    $v = $values->get($valId);
                    if ($v) {
                        $labelParts[] = $v->value;
                        $codeParts[] = $v->code ?: strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $v->value), 0, 3));
                    }
                }

                $baseSku = $template->product_code ?: ProductSkuService::generate((int) $template->company_id);
                $sku = $baseSku . '-' . implode('-', $codeParts);
                $suffix = 1;
                while (Product::where('company_id', $template->company_id)->where('product_code', $sku)->exists()) {
                    $sku = $baseSku . '-' . implode('-', $codeParts) . '-' . $suffix++;
                }

                $variant = Product::create([
                    'company_id' => $template->company_id,
                    'parent_id' => $template->id,
                    'is_template' => false,
                    'variant_signature' => $signature,
                    'name' => $template->name . ' - ' . implode(' / ', $labelParts),
                    'product_code' => $sku,
                    'price' => $template->price,
                    'purchase_price' => $template->purchase_price,
                    'category_id' => $template->category_id,
                    'sub_category_id' => $template->sub_category_id,
                    'unit_id' => $template->unit_id,
                    'brand' => $template->brand,
                    'warehouse_id' => $template->warehouse_id,
                    'item_type' => $template->item_type ?? 'stockable',
                    'track_inventory' => $template->track_inventory ?? true,
                    'status' => $template->status ?? 'active',
                ]);

                foreach ($combo as $attrId => $valId) {
                    DB::table('product_variant_attributes')->insert([
                        'product_id' => $variant->id,
                        'attribute_id' => $attrId,
                        'attribute_value_id' => $valId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $created[] = $variant;
            }
        });

        return $created;
    }

    protected static function cartesian(array $input): array
    {
        $result = [[]];
        foreach ($input as $key => $values) {
            if (empty($values)) {
                continue;
            }
            $append = [];
            foreach ($result as $product) {
                foreach ($values as $item) {
                    $product[$key] = $item;
                    $append[] = $product;
                }
            }
            $result = $append;
        }
        return $result === [[]] ? [] : $result;
    }
}
```

#### 8. `Modules/Inventory/Services/UomConversionService.php`
```php
<?php

namespace Modules\Inventory\Services;

use App\Models\Product;
use Exception;
use Illuminate\Support\Facades\DB;

class UomConversionService
{
    /**
     * Convert an entered quantity in $enteredUnitId to the product's base unit (unit_id).
     */
    public static function toBaseQuantity(Product $product, float $quantity, ?int $enteredUnitId): float
    {
        if (!$enteredUnitId || !$product->unit_id || (int) $enteredUnitId === (int) $product->unit_id) {
            return $quantity;
        }

        $factor = DB::table('product_uom_conversions')
            ->where('product_id', $product->id)
            ->where('from_unit_id', $enteredUnitId)
            ->where('to_unit_id', $product->unit_id)
            ->value('conversion_factor');

        if (!$factor || (float) $factor <= 0) {
            throw new Exception("Missing UoM conversion from unit #{$enteredUnitId} to base unit #{$product->unit_id} for '{$product->name}'.");
        }

        return round($quantity * (float) $factor, 4);
    }
}
```

#### 9. `app/Models/ProductAttribute.php`
```php
<?php

namespace App\Models;

use App\Traits\HasCompany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductAttribute extends BaseModel
{
    use HasCompany;

    protected $table = 'product_attributes';

    protected $fillable = [
        'company_id',
        'name',
        'slug',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function values(): HasMany
    {
        return $this->hasMany(ProductAttributeValue::class, 'attribute_id')->orderBy('sort_order')->orderBy('value');
    }

    public function categoryMappings(): HasMany
    {
        return $this->hasMany(ProductCategoryAttribute::class, 'attribute_id');
    }

    public function isInUse(): bool
    {
        return $this->categoryMappings()->exists();
    }
}
```

#### 10. `app/Models/ProductAttributeValue.php`
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductAttributeValue extends BaseModel
{
    protected $table = 'product_attribute_values';

    protected $fillable = [
        'attribute_id',
        'value',
        'code',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function attribute(): BelongsTo
    {
        return $this->belongsTo(ProductAttribute::class, 'attribute_id');
    }
}
```

#### 11. `app/Models/ProductCategoryAttribute.php`
```php
<?php

namespace App\Models;

use App\Traits\HasCompany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductCategoryAttribute extends BaseModel
{
    use HasCompany;

    protected $table = 'product_category_attributes';

    protected $fillable = [
        'company_id',
        'category_id',
        'sub_category_id',
        'attribute_id',
        'is_required',
        'sort_order',
    ];

    protected $casts = [
        'is_required' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function subCategory(): BelongsTo
    {
        return $this->belongsTo(ProductSubCategory::class, 'sub_category_id');
    }

    public function attribute(): BelongsTo
    {
        return $this->belongsTo(ProductAttribute::class, 'attribute_id');
    }
}
```

---

### C. Modified Existing Files (9 Files — Complete Code)

#### 1. `Modules/Inventory/Entities/InventorySetting.php`

**NEW / FINAL CODE:**
```php
    protected $fillable = [
        'company_id',
        'inventory_opening_locked',
        'enable_product_variants',
        'enable_category_attributes',
        'enable_uom_conversions',
        'enable_decimal_quantities',
    ];

    protected $casts = [
        'inventory_opening_locked' => 'boolean',
        'enable_product_variants' => 'boolean',
        'enable_category_attributes' => 'boolean',
        'enable_uom_conversions' => 'boolean',
        'enable_decimal_quantities' => 'boolean',
    ];

    public static function getForCompany($companyId)
    {
        return self::firstOrCreate(
            ['company_id' => $companyId],
            [
                'inventory_opening_locked' => false,
                'enable_product_variants' => false,
                'enable_category_attributes' => false,
                'enable_uom_conversions' => false,
                'enable_decimal_quantities' => false,
            ]
        );
    }

    public static function isFeatureEnabled(string $feature, $companyId = null): bool
    {
        $companyId = $companyId ?? (company() ? company()->id : null);
        if (!$companyId) {
            return false;
        }

        return (bool) (self::getForCompany($companyId)->{$feature} ?? false);
    }
}
```

**OLD CODE (Before Commit):**
```php
    protected $fillable = [
        'company_id',
        'inventory_opening_locked',
    ];

    protected $casts = [
        'inventory_opening_locked' => 'boolean',
    ];

    public static function getForCompany($companyId)
    {
        return self::firstOrCreate(
            ['company_id' => $companyId],
            ['inventory_opening_locked' => false]
        );
    }
}
```

#### 2. `Modules/Inventory/Resources/views/sections/sidebar.blade.php`
```blade
@if (in_array('inventory', user_modules()) && (user()->permission('view_inventory') != 'none' || in_array('admin', user_roles())))
    <x-menu-item icon="archive" :text="__('inventory::app.menu.inventory')" :active="request()->routeIs('inventory*')">
        <x-slot name="iconPath">
            <path d="M0 2a1 1 0 0 1 1-1h14a1 1 0 0 1 1 1v2a1 1 0 0 1-1 1v7.5a2.5 2.5 0 0 1-2.5 2.5h-9A2.5 2.5 0 0 1 1 13V5a1 1 0 0 1-1-1V2zm2 3v8a1.5 1.5 0 0 0 1.5 1.5h9A1.5 1.5 0 0 0 14 13V5H2zm13-3H1v2h14V2zM5 7.5a.5.5 0 0 1 .5-.5h5a.5.5 0 0 1 0 1h-5a.5.5 0 0 1-.5-.5z"/>
        </x-slot>
        <div class="accordionItemContent pb-2">
            <x-sub-menu-item :link="route('inventory.index')" :text="__('inventory::app.menu.inventory')" :active="request()->routeIs('inventory.index')" />
            
            @if(user()->permission('manage_inventory_products') != 'none' || in_array('admin', user_roles()))
                <x-sub-menu-item :link="route('inventory-products.index')" :text="__('inventory::app.menu.inventoryProducts')" :active="request()->routeIs('inventory-products.*')" />
            @endif
            
            @if(user()->permission('manage_inventory_warehouses') != 'none' || in_array('admin', user_roles()))
                <x-sub-menu-item :link="route('inventory-warehouses.index')" :text="__('inventory::app.menu.inventoryWarehouses')" :active="request()->routeIs('inventory-warehouses.*')" />
            @endif

            @if(user()->permission('manage_inventory_opening_stock') != 'none' || in_array('admin', user_roles()))
                <x-sub-menu-item :link="route('inventory-opening-stock.create')" :text="__('inventory::app.menu.inventoryOpeningStock')" :active="request()->routeIs('inventory-opening-stock.*')" />
            @endif

            @if(user()->permission('manage_inventory_stock_in') != 'none' || in_array('admin', user_roles()))
                <x-sub-menu-item :link="route('inventory-stock-in.index')" :text="__('inventory::app.menu.inventoryStockIn')" :active="request()->routeIs('inventory-stock-in.*')" />
            @endif

            @if(user()->permission('manage_inventory_stock_out') != 'none' || in_array('admin', user_roles()))
                <x-sub-menu-item :link="route('inventory-stock-out.index')" :text="__('inventory::app.menu.inventoryStockOut')" :active="request()->routeIs('inventory-stock-out.*')" />
            @endif

            @if(user()->permission('manage_inventory_returns') != 'none' || in_array('admin', user_roles()))
                <x-sub-menu-item :link="route('inventory-returns.index')" :text="__('inventory::app.menu.inventoryReturns')" :active="request()->routeIs('inventory-returns.*')" />
            @endif

            @if(user()->permission('manage_inventory_assets') != 'none' || in_array('admin', user_roles()))
                <x-sub-menu-item :link="route('inventory-assets.index')" :text="__('inventory::app.menu.inventoryAssets')" :active="request()->routeIs('inventory-assets.*')" />
            @endif

            @if(user()->permission('manage_inventory_adjustments') != 'none' || in_array('admin', user_roles()))
                <x-sub-menu-item :link="route('inventory-adjustments.index')" :text="__('inventory::app.menu.inventoryAdjustments')" :active="request()->routeIs('inventory-adjustments.*')" />
            @endif

            @if(user()->permission('view_inventory_ledger') != 'none' || in_array('admin', user_roles()))
                <x-sub-menu-item :link="route('inventory-ledger.index')" :text="__('inventory::app.menu.inventoryLedger')" :active="request()->routeIs('inventory-ledger.*')" />
            @endif

            @if(user()->permission('view_inventory_reports') != 'none' || in_array('admin', user_roles()))
                <x-sub-menu-item :link="route('inventory-reports.index')" :text="__('inventory::app.menu.inventoryReports')" :active="request()->routeIs('inventory-reports.*')" />
            @endif

            @if(user()->permission('view_inventory') != 'none' || in_array('admin', user_roles()))
                <x-sub-menu-item :link="route('inventory.scan')" :text="'Barcode / QR Scanner'" :active="request()->routeIs('inventory.scan')" />
            @endif

            @if(in_array('admin', user_roles()) || user()->permission('manage_inventory_products') != 'none')
                <x-sub-menu-item :link="route('inventory-settings.index')" :text="'Inventory Settings'" :active="request()->routeIs('inventory-settings.*')" />
            @endif

            @if(\Modules\Inventory\Entities\InventorySetting::isFeatureEnabled('enable_category_attributes') && (in_array('admin', user_roles()) || user()->permission('manage_product_attributes') != 'none'))
                <x-sub-menu-item :link="route('product-attributes.index')" :text="'Product Attributes'" :active="request()->routeIs('product-attributes.*')" />
            @endif
        </div>
    </x-menu-item>
@endif
```

#### 3. `Modules/Inventory/Services/StockManagerService.php`
```php
<?php

namespace Modules\Inventory\Services;

use Illuminate\Support\Facades\DB;
use Modules\Inventory\Entities\InventoryWarehouse;
use Modules\Inventory\Entities\InventoryProductWarehouse;
use Modules\Inventory\Entities\InventoryTransaction;
use Modules\Inventory\Entities\InventoryAuditLog;
use Modules\Inventory\Entities\InventoryProductSerial;
use App\Models\Product;
use Exception;

class StockManagerService
{
    /**
     * Add stock to a specific warehouse and write ledger.
     */
    public static function addStock(
        $companyId, $productId, $warehouseId, $quantity, 
        $transactionType, $referenceNumber, $unitCost = null, 
        $remarks = null, $addedBy = null, $serials = [],
        $sourceType = null, $sourceId = null
    ) {
        if ($quantity <= 0) {
            throw new Exception("Quantity must be greater than zero.");
        }

        $productCheck = Product::find($productId);
        if ($productCheck && !empty($productCheck->is_template)) {
            throw new Exception("Template product '{$productCheck->name}' cannot be issued directly. Select a variant.");
        }

        // Warehouse Rule (D4 Enforcement) & Item Type / Template Guard:
        $product = Product::find($productId);
        if ($product && !empty($product->is_template)) {
            throw new Exception("Template product '{$product->name}' cannot be stocked directly. Select a variant.");
        }
        if ($product && isset($product->track_inventory) && !$product->track_inventory) {
            throw new Exception("Item '{$product->name}' is non-stockable (track_inventory = 0) and cannot be added to inventory.");
        }
        if (in_array($transactionType, ['opening', 'stock_in', 'return', 'grn', 'adjustment'])) {
            if ($product && !empty($product->warehouse_id) && (int)$product->warehouse_id !== (int)$warehouseId) {
                $homeWh = InventoryWarehouse::where('id', $product->warehouse_id)->value('name') ?? "Warehouse #{$product->warehouse_id}";
                $targetWh = InventoryWarehouse::where('id', $warehouseId)->value('name') ?? "Warehouse #{$warehouseId}";
                throw new Exception("Warehouse Rule (D4) Violation: Product '{$product->name}' is assigned to warehouse '{$homeWh}', cannot add stock to warehouse '{$targetWh}'.");
            }
        }

        return DB::transaction(function () use (
            $companyId, $productId, $warehouseId, $quantity, 
            $transactionType, $referenceNumber, $unitCost, 
            $remarks, $addedBy, $serials, $sourceType, $sourceId
        ) {
            // Update warehouse specific stock
            $stock = InventoryProductWarehouse::firstOrCreate([
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
            ]);
            $stock->current_stock += $quantity;
            $stock->save();

            // Insert unique serial records if provided
            if (!empty($serials)) {
                foreach ($serials as $sn) {
                    if (filled($sn)) {
                        InventoryProductSerial::create([
                            'company_id' => $companyId,
                            'product_id' => $productId,
                            'warehouse_id' => $warehouseId,
                            'serial_number' => trim($sn),
                            'status' => 'available',
                        ]);
                    }
                }
            }

            // Create ledger entry
            $transaction = InventoryTransaction::create([
                'company_id' => $companyId,
                'transaction_type' => $transactionType,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'reference_number' => $referenceNumber,
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'in_qty' => $quantity,
                'out_qty' => 0,
                'unit_cost' => $unitCost,
                'remarks' => $remarks,
                'added_by' => $addedBy
            ]);

            // Create Audit Log
            $productName = Product::where('id', $productId)->value('name') ?? "Product #$productId";
            $warehouseName = InventoryWarehouse::where('id', $warehouseId)->value('name') ?? "Warehouse #$warehouseId";
            
            InventoryAuditLog::create([
                'company_id' => $companyId,
                'user_id' => $addedBy,
                'action' => 'stock_in',
                'details' => json_encode([
                    'product' => $productName,
                    'warehouse' => $warehouseName,
                    'quantity' => $quantity,
                    'type' => $transactionType,
                    'ref' => $referenceNumber,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'serials' => $serials
                ])
            ]);

            // Clear low stock alert cache if product recovered stock
            $p = Product::find($productId);
            if ($p && !$p->isLowStock()) {
                \Illuminate\Support\Facades\Cache::forget("low_stock_alert_{$productId}");
            }

            return $transaction;
        });
    }

    /**
     * Remove stock from a warehouse and write ledger, blocking negative stock.
     */
    public static function removeStock(
        $companyId, $productId, $warehouseId, $quantity, 
        $transactionType, $referenceNumber, $remarks = null, $addedBy = null, 
        $serials = [], $stockOutItemId = null, $sourceType = null, $sourceId = null
    ) {
        if ($quantity <= 0) {
            throw new Exception("Quantity must be greater than zero.");
        }

        $productCheck = Product::find($productId);
        if ($productCheck && !empty($productCheck->is_template)) {
            throw new Exception("Template product '{$productCheck->name}' cannot be issued directly. Select a variant.");
        }

        return DB::transaction(function () use (
            $companyId, $productId, $warehouseId, $quantity, 
            $transactionType, $referenceNumber, $remarks, $addedBy, 
            $serials, $stockOutItemId, $sourceType, $sourceId
        ) {
            // Check current stock
            $stock = InventoryProductWarehouse::where('product_id', $productId)
                ->where('warehouse_id', $warehouseId)
                ->first();

            $availableStock = $stock ? $stock->current_stock : 0;

            if ($availableStock < $quantity) {
                $productName = Product::where('id', $productId)->value('name') ?? "Product #$productId";
                throw new Exception("Insufficient stock for '{$productName}'. Available: {$availableStock}, Requested: {$quantity}.");
            }

            // Deduct stock
            $stock->current_stock -= $quantity;
            $stock->save();

            // Update unique serial records status if provided
            if (!empty($serials)) {
                InventoryProductSerial::where('product_id', $productId)
                    ->whereIn('id', $serials)
                    ->update([
                        'status' => 'issued',
                        'stock_out_item_id' => $stockOutItemId
                    ]);
            }

            // Create ledger entry
            $transaction = InventoryTransaction::create([
                'company_id' => $companyId,
                'transaction_type' => $transactionType,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'reference_number' => $referenceNumber,
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'in_qty' => 0,
                'out_qty' => $quantity,
                'remarks' => $remarks,
                'added_by' => $addedBy
            ]);

            // Create Audit Log
            $productName = Product::where('id', $productId)->value('name') ?? "Product #$productId";
            $warehouseName = InventoryWarehouse::where('id', $warehouseId)->value('name') ?? "Warehouse #$warehouseId";

            InventoryAuditLog::create([
                'company_id' => $companyId,
                'user_id' => $addedBy,
                'action' => 'stock_out',
                'details' => json_encode([
                    'product' => $productName,
                    'warehouse' => $warehouseName,
                    'quantity' => $quantity,
                    'type' => $transactionType,
                    'ref' => $referenceNumber,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'serials' => $serials
                ])
            ]);

            return $transaction;
        });
    }

    /**
     * Apply stock adjustments (audit difference, damage, missing, expired).
     */
    public static function adjustStock(
        $companyId, $productId, $warehouseId, $quantity, 
        $adjustmentType, $reason, $referenceNumber, 
        $remarks = null, $addedBy = null, $serials = [],
        $sourceType = null, $sourceId = null
    ) {
        return DB::transaction(function () use (
            $companyId, $productId, $warehouseId, $quantity, 
            $adjustmentType, $reason, $referenceNumber, 
            $remarks, $addedBy, $serials, $sourceType, $sourceId
        ) {
            if ($adjustmentType === 'addition') {
                self::addStock(
                    $companyId, $productId, $warehouseId, $quantity, 
                    'adjustment', $referenceNumber, null, 
                    "Adjustment: {$reason}. {$remarks}", $addedBy, $serials,
                    $sourceType, $sourceId
                );
            } elseif ($adjustmentType === 'deduction') {
                self::removeStock(
                    $companyId, $productId, $warehouseId, $quantity, 
                    'adjustment', $referenceNumber, 
                    "Adjustment: {$reason}. {$remarks}", $addedBy, $serials,
                    null, $sourceType, $sourceId
                );

                if (!empty($serials)) {
                    $newStatus = in_array($reason, ['damage', 'expired']) ? 'damaged' : 'missing';
                    InventoryProductSerial::whereIn('id', $serials)
                        ->update(['status' => $newStatus]);
                }
            } else {
                throw new Exception("Invalid adjustment type: {$adjustmentType}");
            }
        });
    }
}
```

#### 4. `Modules/Inventory/Routes/web.php`
```php
<?php

use Illuminate\Support\Facades\Route;
use Modules\Inventory\Http\Controllers\InventoryController;
use Modules\Inventory\Http\Controllers\InventoryProductController;
use Modules\Inventory\Http\Controllers\InventoryWarehouseController;
use Modules\Inventory\Http\Controllers\InventoryOpeningStockController;
use Modules\Inventory\Http\Controllers\InventoryStockInController;
use Modules\Inventory\Http\Controllers\InventoryStockOutController;
use Modules\Inventory\Http\Controllers\InventoryReturnController;
use Modules\Inventory\Http\Controllers\InventoryAssetController;
use Modules\Inventory\Http\Controllers\InventoryAdjustmentController;
use Modules\Inventory\Http\Controllers\InventoryLedgerController;
use Modules\Inventory\Http\Controllers\InventoryReportController;
use Modules\Inventory\Http\Controllers\InventorySettingController;
use Modules\Inventory\Http\Controllers\ProductAttributeController;

Route::group(['middleware' => 'auth', 'prefix' => 'account'], function () {
    // Main Panel
    Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');

    // Barcode Scanning Utility
    Route::get('inventory-scan', [\Modules\Inventory\Http\Controllers\BarcodeScannerController::class, 'index'])->name('inventory.scan');

    // Inventory Settings
    Route::get('inventory-settings', [InventorySettingController::class, 'index'])->name('inventory-settings.index');
    Route::post('inventory-settings', [InventorySettingController::class, 'update'])->name('inventory-settings.update');

    // Product Attributes (P2)
    Route::get('product-attributes', [ProductAttributeController::class, 'index'])->name('product-attributes.index');
    Route::get('product-attributes/by-category', [ProductAttributeController::class, 'byCategory'])->name('product-attributes.by_category');
    Route::post('product-attributes', [ProductAttributeController::class, 'store'])->name('product-attributes.store');
    Route::post('product-attributes/{id}/toggle', [ProductAttributeController::class, 'toggleActive'])->name('product-attributes.toggle');
    Route::delete('product-attributes/{id}', [ProductAttributeController::class, 'destroy'])->name('product-attributes.destroy');
    Route::post('product-attributes/{attributeId}/values', [ProductAttributeController::class, 'storeValue'])->name('product-attributes.store_value');
    Route::post('product-attributes/map-category', [ProductAttributeController::class, 'mapCategory'])->name('product-attributes.map_category');
    Route::post('inventory-scan/lookup', [\Modules\Inventory\Http\Controllers\BarcodeScannerController::class, 'lookup'])->name('inventory.scan_lookup');
    Route::get('inventory-serials/get-available', [\Modules\Inventory\Http\Controllers\BarcodeScannerController::class, 'getAvailableSerials'])->name('inventory.available_serials');

    // Products catalog
    Route::resource('inventory-products', InventoryProductController::class);

    // Warehouses
    Route::resource('inventory-warehouses', InventoryWarehouseController::class);

    // Opening Stock
    Route::get('inventory-opening-stock/create', [InventoryOpeningStockController::class, 'create'])->name('inventory-opening-stock.create');
    Route::post('inventory-opening-stock', [InventoryOpeningStockController::class, 'store'])->name('inventory-opening-stock.store');
    Route::post('inventory-opening-stock/toggle-lock', [InventoryOpeningStockController::class, 'toggleLock'])->name('inventory-opening-stock.toggle_lock');

    // Stock In (Manual Receive)
    Route::get('inventory-stock-in/get-warehouse-products/{warehouseId}', [InventoryStockInController::class, 'getWarehouseProducts'])->name('inventory-stock-in.get_warehouse_products');
    Route::get('inventory-stock-in/get-product-warehouses/{productId}', [InventoryStockInController::class, 'getProductWarehouses'])->name('inventory-stock-in.get_product_warehouses');
    Route::resource('inventory-stock-in', InventoryStockInController::class);

    // Stock Out (Issues Requests & Approvals)
    Route::get('inventory-stock-out/get-available-products', [InventoryStockOutController::class, 'getAvailableProducts'])->name('inventory-stock-out.get_available_products');
    Route::get('inventory-stock-out/get-product-warehouses/{productId}', [InventoryStockOutController::class, 'getProductWarehouses'])->name('inventory-stock-out.get_product_warehouses');
    Route::get('inventory-stock-out/get-warehouse-products/{warehouseId}', [InventoryStockOutController::class, 'getWarehouseProducts'])->name('inventory-stock-out.get_warehouse_products');
    Route::post('inventory-stock-out/hod-approve/{id}', [InventoryStockOutController::class, 'hodApprove'])->name('inventory-stock-out.hod_approve');
    Route::post('inventory-stock-out/store-approve/{id}', [InventoryStockOutController::class, 'storeApprove'])->name('inventory-stock-out.store_approve');
    Route::post('inventory-stock-out/reject/{id}', [InventoryStockOutController::class, 'reject'])->name('inventory-stock-out.reject');
    Route::resource('inventory-stock-out', InventoryStockOutController::class);

    // Returns
    Route::get('inventory-returns/get-issue-items/{id}', [InventoryReturnController::class, 'getIssueItems'])->name('inventory-returns.get_issue_items');
    Route::resource('inventory-returns', InventoryReturnController::class);

    // Assets Assignment
    Route::resource('inventory-assets', InventoryAssetController::class);

    // Adjustments
    Route::post('inventory-adjustments/approve/{id}', [InventoryAdjustmentController::class, 'approve'])->name('inventory-adjustments.approve');
    Route::post('inventory-adjustments/reject/{id}', [InventoryAdjustmentController::class, 'reject'])->name('inventory-adjustments.reject');
    Route::resource('inventory-adjustments', InventoryAdjustmentController::class);

    // Ledger
    Route::get('inventory-ledger', [InventoryLedgerController::class, 'index'])->name('inventory-ledger.index');

    // Reports
    Route::get('inventory-reports', [InventoryReportController::class, 'index'])->name('inventory-reports.index');
});
```

#### 5. `app/Http/Controllers/ProductController.php`
```php
<?php

namespace App\Http\Controllers;

use App\Models\ProductFiles;
use App\Models\Tax;
use App\Helper\Files;
use App\Helper\Reply;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\Request;
use App\Models\ProductCategory;
use App\Models\ProductSubCategory;
use App\DataTables\ProductsDataTable;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Models\OrderCart;
use App\Models\UnitType;
use Illuminate\Support\Facades\Session;

class ProductController extends AccountBaseController
{

    public function __construct()
    {
        parent::__construct();
        $this->pageTitle = 'app.menu.products';
        $this->middleware(
            function ($request, $next) {
                in_array('client', user_roles()) ? abort_403(!(in_array('orders', $this->user->modules) && user()->permission('add_order') == 'all')) : abort_403(!in_array('products', $this->user->modules));

                return $next($request);
            }
        );
    }

    /**
     * @param  ProductsDataTable $dataTable
     * @return mixed|void
     */
    public function index(ProductsDataTable $dataTable)
    {
        $viewPermission = user()->permission('view_product');
        abort_403(!in_array($viewPermission, ['all', 'added']));

        $productDetails = [];
        $productDetails = OrderCart::all();
        $this->productDetails = $productDetails;

        $this->totalProducts = Product::count();
        $this->cartProductCount = OrderCart::where('client_id', user()->id)->count();

        $this->categories = ProductCategory::all();
        $this->subCategories = ProductSubCategory::all();
        $this->unitTypes = UnitType::all();
        $this->warehouses = \Modules\Inventory\Entities\InventoryWarehouse::all();

        return $dataTable->render('products.index', $this->data);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Contracts\View\View|\Illuminate\Contracts\View\Factory|array
     */
    public function create()
    {
        $this->pageTitle = __('app.menu.addProducts');

        $this->addPermission = user()->permission('add_product');
        abort_403(!in_array($this->addPermission, ['all', 'added']));
        $this->taxes = Tax::all();
        $this->categories = ProductCategory::all();
        $this->subCategories = ProductSubCategory::all();

        $product = new Product();

        $this->unit_types = UnitType::all();
        $this->warehouses = \Modules\Inventory\Entities\InventoryWarehouse::all();
        $this->vendors = \Modules\Procurement\Entities\ProcurementVendor::where('company_id', company()->id)->where('status', 'active')->orderBy('vendor_name')->get();
        $this->brands = \App\Models\ProductBrand::orderBy('brand_name')->get();
        $this->conditions = \App\Models\ProductCondition::orderBy('condition_name')->get();

        if ($product->getCustomFieldGroupsWithFields()) {
            $this->fields = $product->getCustomFieldGroupsWithFields()->fields;
        }


        if (request()->ajax()) {
            $html = view('products.ajax.create', $this->data)->render();

            return Reply::dataOnly(['status' => 'success', 'html' => $html, 'title' => $this->pageTitle]);
        }

        $this->view = 'products.ajax.create';

        return view('products.create', $this->data);
    }

    /**
     * @param  StoreProductRequest $request
     * @return array
     */
    public function store(StoreProductRequest $request)
    {
        $this->addPermission = user()->permission('add_product');
        abort_403(!in_array($this->addPermission, ['all', 'added']));

        $product = new Product();
        $product->name = $request->name;
        $product->price = $request->price;
        $product->taxes = $request->tax ? json_encode($request->tax) : null;
        $product->description = trim_editor($request->description);
        $product->hsn_sac_code = $request->hsn_sac_code;
        $product->unit_id = $request->unit_type;
        $product->allow_purchase = $request->purchase_allow == 'no';
        $product->downloadable = $request->downloadable == 'true';
        $product->category_id = ($request->category_id) ?: null;
        $product->sub_category_id = ($request->sub_category_id) ?: null;
        $product->warehouse_id = ($request->warehouse_id) ?: null;
        $product->brand = $request->brand ?: null;
        $product->minimum_stock = $request->filled('minimum_stock') ? (int)$request->minimum_stock : 0;
        $product->preferred_vendor_id = ($request->preferred_vendor_id) ?: null;
        $product->condition_id = $request->condition_id ?: null;
        $product->remarks = $request->remarks ?: null;
        $product->item_type = $request->item_type ?: 'stockable';
        $product->track_inventory = in_array($product->item_type, ['service', 'expense']) ? false : ($request->has('track_inventory') ? $request->boolean('track_inventory') : true);
        $product->purchase_price = $request->filled('purchase_price') ? $request->purchase_price : null;
        $product->product_code = $request->filled('product_code')
            ? trim($request->product_code)
            : \Modules\Inventory\Services\ProductSkuService::generate(company()->id);

        if (request()->hasFile('downloadable_file') && request()->downloadable == 'true') {
            Files::deleteFile($product->downloadable_file, ProductFiles::FILE_PATH);
            $product->downloadable_file = Files::uploadLocalOrS3(request()->downloadable_file, ProductFiles::FILE_PATH);
        }

        $product->save();

        if ($request->filled('uom_conversions') && $product->unit_id) {
            foreach ($request->uom_conversions as $conv) {
                if (!empty($conv['from_unit_id']) && !empty($conv['conversion_factor']) && (float) $conv['conversion_factor'] > 0) {
                    \Illuminate\Support\Facades\DB::table('product_uom_conversions')->updateOrInsert(
                        [
                            'product_id' => $product->id,
                            'from_unit_id' => (int) $conv['from_unit_id'],
                            'to_unit_id' => (int) $product->unit_id,
                        ],
                        [
                            'conversion_factor' => (float) $conv['conversion_factor'],
                            'updated_at' => now(),
                            'created_at' => now(),
                        ]
                    );
                }
            }
        }

        // Establish Product ↔ Warehouse relationship in inventory_product_warehouse
        if ($product->warehouse_id) {
            \Modules\Inventory\Entities\InventoryProductWarehouse::firstOrCreate(
                ['product_id' => $product->id, 'warehouse_id' => $product->warehouse_id],
                ['current_stock' => 0]
            );
        }

        // To add custom fields data
        if ($request->custom_fields_data) {
            $product->updateCustomFieldData($request->custom_fields_data);
        }


        $redirectUrl = urldecode($request->redirect_url);

        if ($redirectUrl == '') {
            $redirectUrl = route('products.index');
        }

        if($request->add_more == 'true') {
            $html = $this->create();

            return Reply::successWithData(__('messages.recordSaved'), ['html' => $html, 'add_more' => true, 'productID' => $product->id, 'defaultImage' => $request->default_image ?? 0]);
        }

        return Reply::successWithData(__('messages.recordSaved'), ['redirectUrl' => $redirectUrl, 'productID' => $product->id, 'defaultImage' => $request->default_image ?? 0]);

    }

    /**
     * Display the specified resource.
     *
     * @param  int $id
     * @return \Illuminate\Contracts\View\View|\Illuminate\Contracts\View\Factory
     */
    public function show($id)
    {
        $this->product = Product::with('category', 'subCategory', 'warehouse', 'preferredVendor')->findOrFail($id)->withCustomFields();
        $this->viewPermission = user()->permission('view_product');
        abort_403(!($this->viewPermission == 'all' || ($this->viewPermission == 'added' && $this->product->added_by == user()->id)));

        $this->taxes = Tax::withTrashed()->get();
        $this->pageTitle = $this->product->name;

        $this->taxValue = '';
        $taxes = [];

        foreach ($this->taxes as $tax) {
            if ($this->product && isset($this->product->taxes) && array_search($tax->id, json_decode($this->product->taxes)) !== false) {
                $taxes[] = $tax->tax_name . ' : ' . $tax->rate_percent . '%';
            }
        }

        $this->taxValue = implode(', ', $taxes);

        if ($this->product->getCustomFieldGroupsWithFields()) {
            $this->fields = $this->product->getCustomFieldGroupsWithFields()->fields;
        }

        if (request()->ajax()) {
            $html = view('products.ajax.show', $this->data)->render();

            return Reply::dataOnly(['status' => 'success', 'html' => $html, 'title' => $this->pageTitle]);
        }

        $this->view = 'products.ajax.show';

        return view('products.create', $this->data);

    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int $id
     * @return \Illuminate\Contracts\View\View|\Illuminate\Contracts\View\Factory
     */
    public function edit($id)
    {
        $this->product = Product::findOrFail($id)->withCustomFields();

        $this->editPermission = user()->permission('edit_product');
        abort_403(!($this->editPermission == 'all' || ($this->editPermission == 'added' && $this->product->added_by == user()->id)));

        $this->taxes = Tax::all();
        $this->categories = ProductCategory::all();
        $this->unit_types = UnitType::all();
        $this->subCategories = !is_null($this->product->sub_category_id) ? ProductSubCategory::where('category_id', $this->product->category_id)->get() : [];
        $this->warehouses = \Modules\Inventory\Entities\InventoryWarehouse::all();
        $this->vendors = \Modules\Procurement\Entities\ProcurementVendor::where('company_id', company()->id)->where('status', 'active')->orderBy('vendor_name')->get();
        $this->brands = \App\Models\ProductBrand::orderBy('brand_name')->get();
        $this->conditions = \App\Models\ProductCondition::orderBy('condition_name')->get();
        $this->pageTitle = __('app.update') . ' ' . __('app.menu.products');


        $images = [];

        if (isset($this->product) && isset($this->product->files)) {
            foreach ($this->product->files as $file) {
                $image['id'] = $file->id;
                $image['name'] = $file->filename;
                $image['hashname'] = $file->hashname;
                $image['file_url'] = $file->file_url;
                $image['size'] = $file->size;
                $images[] = $image;
            }
        }

        $this->images = json_encode($images);

        if ($this->product->getCustomFieldGroupsWithFields()) {
            $this->fields = $this->product->getCustomFieldGroupsWithFields()->fields;
        }

        if (request()->ajax()) {
            $html = view('products.ajax.edit', $this->data)->render();

            return Reply::dataOnly(['status' => 'success', 'html' => $html, 'title' => $this->pageTitle]);
        }

        $this->view = 'products.ajax.edit';

        return view('products.create', $this->data);

    }

    /**
     * @param  UpdateProductRequest $request
     * @param  int                  $id
     * @return array|void
     * @throws \Froiden\RestAPI\Exceptions\RelatedResourceNotFoundException
     */
    public function update(UpdateProductRequest $request, $id)
    {
        $product = Product::findOrFail($id)->withCustomFields();
        $this->editPermission = user()->permission('edit_product');

        abort_403(!($this->editPermission == 'all' || ($this->editPermission == 'added' && $product->added_by == user()->id)));

        $product->name = $request->name;
        $product->price = $request->price;
        $product->taxes = $request->tax ? json_encode($request->tax) : null;
        $product->hsn_sac_code = $request->hsn_sac_code;
        $product->unit_id = $request->unit_type;
        $product->description = trim_editor($request->description);
        $product->allow_purchase = ($request->purchase_allow == 'no') ? true : false;
        $product->downloadable = ($request->downloadable == 'true') ? true : false;
        $product->category_id = ($request->category_id) ? $request->category_id : null;
        $product->sub_category_id = ($request->sub_category_id) ? $request->sub_category_id : null;
        if ($request->has('warehouse_id')) {
            $product->warehouse_id = $request->warehouse_id ?: null;
        }
        if ($request->has('brand')) {
            $product->brand = $request->brand ?: null;
        }
        if ($request->has('minimum_stock')) {
            $product->minimum_stock = $request->filled('minimum_stock') ? (int)$request->minimum_stock : 0;
        }
        if ($request->has('preferred_vendor_id')) {
            $product->preferred_vendor_id = $request->preferred_vendor_id ?: null;
        }
        if ($request->has('condition_id')) {
            $product->condition_id = $request->condition_id ?: null;
        }
        if ($request->has('remarks')) {
            $product->remarks = $request->remarks ?: null;
        }

        if (request()->hasFile('downloadable_file') && request()->downloadable == 'true') {
            Files::deleteFile($product->downloadable_file, ProductFiles::FILE_PATH);
            $product->downloadable_file = Files::uploadLocalOrS3(request()->downloadable_file, ProductFiles::FILE_PATH);
        }
        elseif (request()->downloadable == 'true' && $product->downloadable_file == null) {
            $product->downloadable = false;
        }

        // change default image
        if (!request()->hasFile('file')) {
            $product->default_image = request()->default_image;
        }

        $product->save();

        if ($request->filled('uom_conversions') && $product->unit_id) {
            foreach ($request->uom_conversions as $conv) {
                if (!empty($conv['from_unit_id']) && !empty($conv['conversion_factor']) && (float) $conv['conversion_factor'] > 0) {
                    \Illuminate\Support\Facades\DB::table('product_uom_conversions')->updateOrInsert(
                        [
                            'product_id' => $product->id,
                            'from_unit_id' => (int) $conv['from_unit_id'],
                            'to_unit_id' => (int) $product->unit_id,
                        ],
                        [
                            'conversion_factor' => (float) $conv['conversion_factor'],
                            'updated_at' => now(),
                            'created_at' => now(),
                        ]
                    );
                }
            }
        }

        // Synchronize Product ↔ Warehouse relationship in inventory_product_warehouse
        if ($product->warehouse_id) {
            \Modules\Inventory\Entities\InventoryProductWarehouse::firstOrCreate(
                ['product_id' => $product->id, 'warehouse_id' => $product->warehouse_id],
                ['current_stock' => 0]
            );
        }

        // To add custom fields data
        if ($request->custom_fields_data) {
            $product->updateCustomFieldData($request->custom_fields_data);
        }

        return Reply::successWithData(__('messages.updateSuccess'), ['redirectUrl' => route('products.index'), 'defaultImage' => $request->default_image ?? 0]);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int $id
     * @return array
     */
    public function destroy($id)
    {
        $products = Product::findOrFail($id);
        $this->deletePermission = user()->permission('delete_product');
        abort_403(!($this->deletePermission == 'all' || ($this->deletePermission == 'added' && $products->added_by == user()->id)));

        $products->delete();

        return Reply::successWithData(__('messages.deleteSuccess'), ['redirectUrl' => route('products.index')]);
    }

    /**
     * XXXXXXXXXXX
     *
     * @return array
     */
    public function applyQuickAction(Request $request)
    {
        switch ($request->action_type) {
        case 'delete':
            $this->deleteRecords($request);

            return Reply::success(__('messages.deleteSuccess'));
        case 'change-purchase':
            $this->allowPurchase($request);

            return Reply::success(__('messages.updateSuccess'));
        default:
            return Reply::error(__('messages.selectAction'));
        }
    }

    protected function deleteRecords($request)
    {
        abort_403(user()->permission('delete_product') != 'all');

        Product::whereIn('id', explode(',', $request->row_ids))->forceDelete();
    }

    protected function allowPurchase($request)
    {
        abort_403(user()->permission('edit_product') != 'all');

        Product::whereIn('id', explode(',', $request->row_ids))->update(['allow_purchase' => $request->status]);
    }

    public function addCartItem(Request $request)
    {
        $newItem = $request->productID;

           $orderExist = OrderCart::where('product_id', '=', $newItem)->where('client_id', user()->id)->exists();
           $quantity = 1;

        if ($orderExist == true) {
                $orderCartUpdate = OrderCart::where('product_id', '=', $newItem)->where('client_id', user()->id)->first();

                $quantity = ($request->has('quantity')) ? $request->quantity : $orderCartUpdate->quantity + 1;

                OrderCart::where('product_id', '=', $newItem)->where('client_id', user()->id)->update(
                    [
                        'quantity' => $quantity,
                        'amount' => $orderCartUpdate->unit_price * $quantity,
                    ]
                );
            $productDetails[] = OrderCart::where('product_id', '=', $newItem)->first();

        } else {
            $productDetails = Product::where('id', $newItem)->first();

            $product = new OrderCart();
            $product->product_id = $productDetails->id;
            $product->client_id = user()->id;
            $product->item_name = $productDetails->name;
            $product->description = $productDetails->description;
            $product->type = 'item';
            $product->quantity = $quantity;
            $product->unit_price = $productDetails->price;
            $product->amount = $productDetails->price;
            $product->taxes = $productDetails->taxes;
            $product->unit_id = $productDetails->unit_id;
            $product->hsn_sac_code = $productDetails->hsn_sac_code;
            $product->save();

        if ($request->filled('uom_conversions') && $product->unit_id) {
            foreach ($request->uom_conversions as $conv) {
                if (!empty($conv['from_unit_id']) && !empty($conv['conversion_factor']) && (float) $conv['conversion_factor'] > 0) {
                    \Illuminate\Support\Facades\DB::table('product_uom_conversions')->updateOrInsert(
                        [
                            'product_id' => $product->id,
                            'from_unit_id' => (int) $conv['from_unit_id'],
                            'to_unit_id' => (int) $product->unit_id,
                        ],
                        [
                            'conversion_factor' => (float) $conv['conversion_factor'],
                            'updated_at' => now(),
                            'created_at' => now(),
                        ]
                    );
                }
            }
        }
            $productDetails = $product;

        }

        $cartProduct = OrderCart::where('client_id', user()->id)->count();

        if (!$request->has('cartType')) {

            return response(Reply::successWithData(__('messages.recordSaved'), ['status' => 'success', 'cartProduct' => $cartProduct, 'productItems' => $productDetails]));

        }

    }

    public function removeCartItem(Request $request, $id)
    {
        if ($request->type == 'all_data') {

            $products = OrderCart::where('client_id', $id)->delete();
            $productDetails = OrderCart::where('client_id', $id)->count();

        } else {

            $products = OrderCart::findOrFail($id);
            $products->delete();

            $productDetails = OrderCart::where('id', $id)->where('client_id', user()->id)->get();
        }


        return response(Reply::successWithData(__('messages.deleteSuccess'), ['status' => 'success', 'productItems' => $productDetails ]))->cookie('productDetails', json_encode($productDetails));

    }

    public function emptyCart()
    {

        if (request()->ajax()) {
            $html = view('products.ajax.empty_cart', $this->data)->render();
            return Reply::dataOnly(['status' => 'success', 'html' => $html, 'title' => $this->pageTitle]);
        }

        $this->view = 'products.ajax.empty_cart';
        return view('products.create', $this->data);

    }

    public function cart(Request $request)
    {
        abort_403(!in_array('client', user_roles()));

        $this->lastOrder = Order::lastOrderNumber() + 1;
        $this->invoiceSetting = invoice_setting();
        $this->taxes = Tax::all();

        $this->products = OrderCart::where('client_id', '=', user()->id)->get();

        if (request()->ajax()) {

            $html = view('products.ajax.cart', $this->data)->render();

            return Reply::dataOnly(['status' => 'success', 'html' => $html, 'title' => $this->pageTitle]);
        }

        $this->view = 'products.ajax.cart';

        return view('products.create', $this->data);
    }

    public function allProductOption()
    {
        $products = Product::where('company_id', company()->id)->with('unit')->orderBy('name')->get();

        $option = '';

        foreach ($products as $item) {
            $unitType = $item->unit ? $item->unit->unit_type : 'Pcs';
            $option .= '<option value="' . $item->id . '" data-rate="' . $item->price . '" data-price="' . $item->price . '" data-name="' . htmlspecialchars($item->name, ENT_QUOTES) . '" data-unit="' . htmlspecialchars($unitType, ENT_QUOTES) . '"> ' . htmlspecialchars($item->name) . ($item->price > 0 ? ' (' . currency_format($item->price) . ')' : '') . '</option>';
        }

        return Reply::dataOnly(['products' => $option]);
    }

}
```

#### 6. `app/Http/Requests/Product/StoreProductRequest.php`
```php
<?php

namespace App\Http\Requests\Product;

use App\Http\Requests\CoreRequest;
use App\Traits\CustomFieldsRequestTrait;

class StoreProductRequest extends CoreRequest
{
    use CustomFieldsRequestTrait;

    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        $rules = [
            'name' => [
                'required',
                \Illuminate\Validation\Rule::unique('products')->where(function ($query) {
                    return $query->where('company_id', company()->id);
                })
            ],
            'product_code' => [
                'nullable',
                'string',
                'max:50',
                \Illuminate\Validation\Rule::unique('products')->where(function ($query) {
                    return $query->where('company_id', company()->id);
                })
            ],
            'price' => 'required|numeric',
            'downloadable_file' => 'required_if:downloadable,true|file',
            'warehouse_id' => 'required|exists:inventory_warehouses,id',
            'minimum_stock' => 'required|integer|min:0',
            'brand' => 'nullable|string|max:191',
            'preferred_vendor_id' => 'nullable|exists:vendors,id',
            'condition_id' => 'nullable|integer|exists:product_conditions,id',
            'remarks' => 'nullable|string',
            'item_type' => 'nullable|in:stockable,consumable,service,expense,fixed_asset',
            'track_inventory' => 'nullable|boolean',
            'purchase_price' => 'nullable|numeric|min:0',
        ];

        $rules = $this->customFieldRules($rules);

        return $rules;
    }

    public function messages()
    {
        return [
            'downloadable_file.required_if' => __('validation.required', ['attribute' => __('app.downloadableFile')]),
        ];
    }

    public function attributes()
    {
        $attributes = [];

        $attributes = $this->customFieldsAttributes($attributes);

        return $attributes;
    }

}
```

#### 7. `app/Http/Requests/Product/UpdateProductRequest.php`
```php
<?php

namespace App\Http\Requests\Product;

use App\Http\Requests\CoreRequest;
use App\Traits\CustomFieldsRequestTrait;

class UpdateProductRequest extends CoreRequest
{
    use CustomFieldsRequestTrait;

    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        $rules = [
            'name' => [
                'required',
                \Illuminate\Validation\Rule::unique('products')->where(function ($query) {
                    return $query->where('company_id', company()->id);
                })->ignore($this->route('product'))
            ],
            'product_code' => [
                'nullable',
                'string',
                'max:50',
                \Illuminate\Validation\Rule::unique('products')->where(function ($query) {
                    return $query->where('company_id', company()->id);
                })->ignore($this->route('product'))
            ],
            'price' => 'required|numeric',
            'downloadable_file' => 'nullable|file',
            'warehouse_id' => 'required|exists:inventory_warehouses,id',
            'minimum_stock' => 'required|integer|min:0',
            'brand' => 'nullable|string|max:191',
            'preferred_vendor_id' => 'nullable|exists:vendors,id',
            'condition_id' => 'nullable|integer|exists:product_conditions,id',
            'remarks' => 'nullable|string',
            'item_type' => 'nullable|in:stockable,consumable,service,expense,fixed_asset',
            'track_inventory' => 'nullable|boolean',
            'purchase_price' => 'nullable|numeric|min:0',
        ];

        $rules = $this->customFieldRules($rules);

        return $rules;
    }

    public function attributes()
    {
        $attributes = [];

        $attributes = $this->customFieldsAttributes($attributes);

        return $attributes;
    }

}
```

#### 8. `app/Models/Product.php`
```php
<?php

namespace App\Models;

use App\Traits\CustomFieldsTrait;
use App\Traits\HasCompany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Inventory\Traits\InventoryProductTrait;
use Modules\Inventory\Entities\InventoryWarehouse;
use Stripe\OrderItem;

class Product extends BaseModel
{

    use HasCompany;
    use HasFactory, CustomFieldsTrait, InventoryProductTrait;

    protected $table = 'products';
    const FILE_PATH = 'products';

    protected $fillable = [
        'company_id',
        'name',
        'price',
        'description',
        'taxes',
        'product_code',
        'brand',
        'barcode_qr_code',
        'warehouse_id',
        'unit_id',
        'category_id',
        'sub_category_id',
        'minimum_stock',
        'status',
        'has_serial_tracking',
        'inventory_image',
        'preferred_vendor_id',
        'condition_id',
        'remarks',
        'item_type',
        'track_inventory',
        'purchase_price',
        'parent_id',
        'is_template',
        'variant_signature',
    ];

    protected $appends = ['total_amount', 'image_url', 'download_file_url'];

    protected $with = ['tax'];

    const CUSTOM_FIELD_MODEL = 'App\Models\Product';

    protected static function booted()
    {
        parent::booted();

        static::creating(function ($product) {
            if (empty($product->product_code)) {
                $maxId = (int) static::withoutGlobalScopes()->max('id');
                $product->product_code = 'PRD-' . str_pad($maxId + 1, 5, '0', STR_PAD_LEFT);
            }
            if (empty($product->warehouse_id)) {
                $defaultWarehouse = InventoryWarehouse::where('status', 'active')->first();
                if ($defaultWarehouse) {
                    $product->warehouse_id = $defaultWarehouse->id;
                }
            }
        });
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(InventoryWarehouse::class, 'warehouse_id');
    }

    public function preferredVendor(): BelongsTo
    {
        return $this->belongsTo(\Modules\Procurement\Entities\ProcurementVendor::class, 'preferred_vendor_id');
    }

    public function getImageUrlAttribute()
    {
        if (app()->environment(['development','demo']) && str_contains($this->default_image, 'http')) {
            return $this->default_image;
        }

        return ($this->default_image) ? asset_url_local_s3(Product::FILE_PATH . '/' . $this->default_image) : '';
    }

    public function getDownloadFileUrlAttribute()
    {
        return ($this->downloadable_file) ? asset_url_local_s3(Product::FILE_PATH . '/' . $this->downloadable_file) : null;
    }

    public function tax(): BelongsTo
    {
        return $this->belongsTo(Tax::class)->withTrashed();
    }

    public function leads(): BelongsToMany
    {
        return $this->belongsToMany(Lead::class, 'lead_products');
    }

    public static function taxbyid($id)
    {
        return Tax::where('id', $id)->withTrashed();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'parent_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(Product::class, 'parent_id');
    }

    public function scopeNonTemplate($query)
    {
        return $query->where('is_template', false);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(UnitType::class, 'unit_id');
    }

    public function subCategory(): BelongsTo
    {
        return $this->belongsTo(ProductSubCategory::class, 'sub_category_id');
    }

    public function condition(): BelongsTo
    {
        return $this->belongsTo(ProductCondition::class, 'condition_id');
    }

    public function getTotalAmountAttribute()
    {

        if (!is_null($this->price) && !is_null($this->tax)) {
            return (int)$this->price + ((int)$this->price * ((int)$this->tax->rate_percent / 100));
        }

        return '';
    }

    public function files(): HasMany
    {
        return $this->hasMany(ProductFiles::class, 'product_id')->orderBy('id', 'desc');
    }

    public function getTaxListAttribute()
    {
        $productItem = Product::findOrFail($this->id);
        $taxes = '';

        if ($productItem && $productItem->taxes) {
            $numItems = count(json_decode($productItem->taxes));

            if (!is_null($productItem->taxes)) {
                foreach (json_decode($productItem->taxes) as $index => $tax) {
                    $tax = $this->taxbyid($tax)->first();
                    $taxes .= $tax->tax_name . ': ' . $tax->rate_percent . '%';

                    $taxes = ($index + 1 != $numItems) ? $taxes . ', ' : $taxes;
                }
            }
        }

        return $taxes;
    }

    public function orderItem(): HasMany
    {
        return $this->hasMany(OrderItems::class, 'product_id');

    }
    
}
```

#### 9. `resources/views/products/ajax/create.blade.php`
```blade
@php
    $addProductCategoryPermission = user()->permission('manage_product_category');
    $addProductSubCategoryPermission = user()->permission('manage_product_sub_category');
@endphp

<link rel="stylesheet" href="{{ asset('vendor/css/dropzone.min.css') }}">

<div class="row">
    <div class="col-sm-12">
        <x-form id="save-product-form">
            @include('sections.password-autocomplete-hide')

            <div class="add-client bg-white rounded">
                <h4 class="mb-0 p-20 f-21 font-weight-normal text-capitalize border-bottom-grey d-flex justify-content-between align-items-center">
                    @lang('app.menu.addProducts')
                    @if(request()->redirect_url == 'no')
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    @endif
                </h4>
                <div class="row p-20">
                    <div class="col-lg-12">
                        <div class="row">

                            <input type="hidden" id="hiddenProductId">

                            <div class="col-lg-4 col-md-6">
                                <x-forms.text fieldId="name" :fieldLabel="__('app.name')" fieldName="name"
                                              fieldRequired="true" :fieldPlaceholder="__('placeholders.productName')">
                                </x-forms.text>
                            </div>

                            <div class="col-lg-4 col-md-6">
                                <x-forms.label class="my-3" fieldId=""
                                               :fieldLabel="__('modules.productCategory.productCategory')">
                                </x-forms.label>
                                <x-forms.input-group>
                                    <select class="form-control select-picker" name="category_id"
                                            id="product_category_id" data-live-search="true">
                                        <option value="">--</option>
                                        @foreach ($categories as $category)
                                            <option value="{{ $category->id }}">
                                                {{ mb_ucwords($category->category_name) }}</option>
                                        @endforeach
                                    </select>

                                    @if ($addProductCategoryPermission == 'all' || $addProductCategoryPermission == 'added')
                                        <x-slot name="append">
                                            <button id="add-category" type="button"
                                                    data-toggle="tooltip"
                                                    data-original-title="{{ __('app.add').' '.__('modules.productCategory.productCategory') }}"
                                                    class="btn btn-outline-secondary border-grey">@lang('app.add')</button>
                                        </x-slot>
                                    @endif
                                </x-forms.input-group>
                            </div>

                            <div class="col-lg-4 col-md-6">
                                <x-forms.label class="my-3" fieldId=""
                                               :fieldLabel="__('modules.productCategory.productSubCategory')">
                                </x-forms.label>
                                <x-forms.input-group>
                                    <select class="form-control select-picker" name="sub_category_id" id="sub_category_id" data-live-search="true">
                                        <option value="">@lang('messages.noProductSubCategoryAdded')</option>
                                        @foreach ($subCategories as $subCategory)
                                            <option value="{{ $subCategory->id }}">
                                                {{ mb_ucwords($subCategory->category_name) }}</option>
                                        @endforeach
                                    </select>

                                    @if ($addProductSubCategoryPermission == 'all' || $addProductSubCategoryPermission == 'added')
                                        <x-slot name="append">
                                            <button id="add-sub-category" type="button" data-toggle="tooltip" data-original-title="{{ __('app.add').' '.__('modules.productCategory.productSubCategory') }}" class="btn btn-outline-secondary border-grey">@lang('app.add')</button>
                                        </x-slot>
                                    @endif
                                </x-forms.input-group>
                            </div>

                            <div class="col-lg-4 col-md-6">
                                <x-forms.number class="mr-0 mr-lg-2 mr-md-2" :fieldLabel="__('app.price')"
                                                fieldName="price" fieldId="price" fieldRequired="true"
                                                :fieldPlaceholder="__('placeholders.price')"
                                                fieldValue="0"/>
                            </div>

                            <div class="col-lg-4 col-md-6">
                                <x-forms.number fieldId="purchase_price" fieldLabel="Purchase Price"
                                                fieldName="purchase_price" fieldPlaceholder="0.00" />
                            </div>

                            <div class="col-lg-4 col-md-6">
                                <x-forms.label class="my-3" fieldId="item_type" fieldLabel="Item Type" />
                                <select class="form-control select-picker" name="item_type" id="item_type">
                                    <option value="stockable" selected>Stockable</option>
                                    <option value="consumable">Consumable</option>
                                    <option value="service">Service</option>
                                    <option value="expense">Expense</option>
                                    <option value="fixed_asset">Fixed Asset</option>
                                </select>
                            </div>

                            @if(\Modules\Inventory\Entities\InventorySetting::isFeatureEnabled('enable_category_attributes'))
                                <div class="col-12">
                                    <div class="row" id="category-attributes-container"></div>
                                </div>
                            @endif

                            <div class="col-lg-4 col-md-6">
                                <x-forms.label class="my-3" fieldId="" :fieldLabel="__('modules.unitType.unitType')">
                                </x-forms.label>
                                <x-forms.input-group>
                                    <select class="form-control select-picker" name="unit_type" id="unit_type_id"
                                            data-live-search="true">
                                        @foreach ($unit_types as $unit_type)
                                            <option @if($unit_type->default == 1) selected @endif value="{{ $unit_type->id }}">{{ ucwords($unit_type->unit_type) }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @if(in_array(user()->permission('add_product'), ['all', 'added']) || in_array(user()->permission('edit_product'), ['all', 'added']))
                                        <x-slot name="append">
                                            <button id="add-unit-type" type="button" class="btn btn-outline-secondary border-grey" data-toggle="tooltip" data-original-title="{{ __('app.add') }} {{ __('modules.unitType.unitType') }}">@lang('app.add')</button>
                                        </x-slot>
                                    @endif
                                </x-forms.input-group>
                            </div>

                            @if(\Modules\Inventory\Entities\InventorySetting::isFeatureEnabled('enable_uom_conversions'))
                                <div class="col-lg-4 col-md-6">
                                    <label class="f-14 text-dark-grey mb-12 mt-3">Convert From Unit (e.g. Box)</label>
                                    <select name="uom_conversions[0][from_unit_id]" class="form-control select-picker" data-live-search="true">
                                        <option value="">-- From Unit (e.g. Box) --</option>
                                        @foreach ($unit_types as $unit_type)
                                            <option value="{{ $unit_type->id }}">{{ $unit_type->unit_type }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-lg-4 col-md-6">
                                    <label class="f-14 text-dark-grey mb-12 mt-3">Factor (1 From = ? <span id="uom-base-unit-label" class="font-weight-bold text-primary">Base Unit</span>)</label>
                                    <input type="number" step="0.0001" min="0.0001" name="uom_conversions[0][conversion_factor]" class="form-control height-35 f-14" placeholder="e.g. 12">
                                </div>
                            @endif

                            <div class="col-lg-4 col-md-6">
                                <x-forms.label class="my-3" fieldId="" :fieldLabel="__('modules.invoices.tax')">
                                </x-forms.label>
                                <x-forms.input-group>
                                    <select class="form-control select-picker" name="tax[]" id="tax_id"
                                            data-live-search="true" multiple="true">
                                        @foreach ($taxes as $tax)
                                            <option value="{{ $tax->id }}">{{ strtoupper($tax->tax_name) }}:
                                                {{ $tax->rate_percent }}%
                                            </option>
                                        @endforeach
                                    </select>

                                    @if (user()->permission('manage_tax') == 'all')
                                        <x-slot name="append">
                                            <button id="add-tax" type="button"
                                            data-toggle="tooltip"
                                            data-original-title="{{ __('app.add').' '.__('modules.invoices.tax') }}"
                                            class="btn btn-outline-secondary border-grey">@lang('app.add')</button>
                                        </x-slot>
                                    @endif
                                </x-forms.input-group>
                            </div>

                            <div class="col-lg-4 col-md-6">
                                <x-forms.text fieldId="hsn_sac_code" :fieldLabel="__('app.hsnSac')"
                                              fieldName="hsn_sac_code"
                                              :fieldPlaceholder="__('placeholders.hsnSac')">
                                </x-forms.text>
                            </div>

                            @if(isset($warehouses) && count($warehouses) > 0)
                            <div class="col-lg-4 col-md-6">
                                <x-forms.label class="my-3" fieldId="warehouse_id" :fieldLabel="'Warehouse / Store'" fieldRequired="true">
                                </x-forms.label>
                                <select class="form-control select-picker" name="warehouse_id" id="warehouse_id" data-live-search="true" required>
                                    <option value="">-- Select Warehouse / Store --</option>
                                    @foreach ($warehouses as $wh)
                                        <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @endif

                            <div class="col-lg-4 col-md-6">
                                <x-forms.label class="my-3" fieldId="brand" :fieldLabel="'Brand'">
                                </x-forms.label>
                                <x-forms.input-group>
                                    <select class="form-control select-picker" name="brand" id="brand" data-live-search="true">
                                        <option value="">Without Brand</option>
                                        @if(isset($brands))
                                            @foreach ($brands as $brandItem)
                                                @php $bName = is_object($brandItem) ? $brandItem->brand_name : $brandItem; @endphp
                                                <option value="{{ $bName }}">{{ $bName }}</option>
                                            @endforeach
                                        @endif
                                    </select>
                                    <x-slot name="append">
                                        <button id="add-brand" type="button" class="btn btn-outline-secondary border-grey" data-toggle="tooltip" data-original-title="Add New Brand">@lang('app.add')</button>
                                    </x-slot>
                                </x-forms.input-group>
                            </div>

                            <div class="col-lg-4 col-md-6">
                                <x-forms.label class="my-3" fieldId="condition_id" :fieldLabel="__('modules.productCondition.condition')">
                                </x-forms.label>
                                <x-forms.input-group>
                                    <select class="form-control select-picker" name="condition_id" id="condition_id" data-live-search="true">
                                        <option value="">--</option>
                                        @if(isset($conditions))
                                            @foreach ($conditions as $cond)
                                                <option value="{{ $cond->id }}">{{ $cond->condition_name }}</option>
                                            @endforeach
                                        @endif
                                    </select>
                                    @if(in_array(user()->permission('add_product'), ['all', 'added']) || in_array(user()->permission('edit_product'), ['all', 'added']))
                                        <x-slot name="append">
                                            <button id="add-condition" type="button" class="btn btn-outline-secondary border-grey" data-toggle="tooltip" data-original-title="{{ __('app.add') }} {{ __('modules.productCondition.condition') }}">@lang('app.add')</button>
                                        </x-slot>
                                    @endif
                                </x-forms.input-group>
                            </div>

                            <div class="col-lg-4 col-md-6">
                                <x-forms.number class="mr-0 mr-lg-2 mr-md-2" :fieldLabel="'Minimum Stock (According To Contract)'"
                                                fieldName="minimum_stock" fieldId="minimum_stock"
                                                :fieldPlaceholder="'0'"
                                                fieldValue="0" fieldMin="0"
                                                fieldRequired="true"/>
                            </div>

                            <div class="col-lg-4 col-md-6">
                                <x-forms.label class="my-3" fieldId="preferred_vendor_id" :fieldLabel="'Preferred Vendor'">
                                </x-forms.label>
                                <select class="form-control select-picker" name="preferred_vendor_id" id="preferred_vendor_id" data-live-search="true">
                                    <option value="">-- Select Preferred Vendor --</option>
                                    @if(isset($vendors))
                                        @foreach ($vendors as $vendor)
                                            <option value="{{ $vendor->id }}">
                                                {{ \Illuminate\Support\Str::limit($vendor->vendor_name, 35) }} ({{ $vendor->vendor_code ?: 'VEND-'.$vendor->id }})
                                            </option>
                                        @endforeach
                                    @endif
                                </select>
                            </div>

                            <div class="col-lg-4 col-md-6 mt-5">
                                <x-forms.checkbox class="mr-0 mr-lg-2 mr-md-2" :fieldLabel="__('app.purchaseAllow')"
                                                  fieldName="purchase_allow" fieldId="purchase_allow" fieldValue="no"
                                                  fieldRequired="true"/>
                            </div>
                            <div class="col-lg-4 col-md-6 mt-5">
                                <x-forms.checkbox class="mr-0 mr-lg-2 mr-md-2" :fieldLabel="__('app.downloadable')"
                                                  fieldName="downloadable" fieldId="downloadable" fieldValue="true"
                                                  fieldRequired="true" :popover="__('messages.downloadable')"/>
                            </div>

                            <div class="col-lg-12 col-xl-12  mt-2 downloadable d-none">
                                <x-forms.file class="mr-0 mr-lg-2 mr-md-2" :fieldLabel="__('app.downloadableFile')"
                                              fieldName="downloadable_file" fieldId="downloadable_file"
                                              fieldRequired="true"/>
                            </div>
                            <div class="col-md-12 mt-3">
                                <div class="form-group">
                                    <x-forms.label class="my-3" fieldId="description-text"
                                                   :fieldLabel="__('app.description')">
                                    </x-forms.label>
                                    <textarea name="description" id="description-text" rows="4"
                                              class="form-control"></textarea>
                                </div>
                            </div>
                            <div class="col-md-12">
                                <x-forms.textarea fieldId="remarks" :fieldLabel="'Remarks'" fieldName="remarks"
                                    fieldPlaceholder="Enter remarks" />
                            </div>
                            <div class="col-lg-12">
                                <x-forms.file-multiple class="mr-0 mr-lg-2 mr-md-2" :fieldLabel="__('app.menu.addFile')" fieldName="file" fieldId="file-upload-dropzone-product"/>
                            </div>
                            <input type ="hidden" name="add_more" value="false" id="add_more" />
                            <input type="hidden" name="redirect_url" value="{{ request()->redirect_url }}" />
                        </div>
                    </div>

                </div>

                <x-forms.custom-field :fields="$fields"></x-forms.custom-field>


                <x-form-actions>
                    <x-forms.button-primary id="save-product" class="mr-3" icon="check">@lang('app.save')
                    </x-forms.button-primary>
                    <x-forms.button-secondary class="mr-3" id="save-more-product" icon="check-double">@lang('app.saveAddMore')
                    </x-forms.button-secondary>
                    @if(request()->redirect_url == 'no')
                        <button type="button" class="btn-cancel rounded f-14 p-2 border-0" data-dismiss="modal">@lang('app.cancel')</button>
                    @else
                        <x-forms.button-cancel :link="route('products.index')" class="border-0">@lang('app.cancel')
                        </x-forms.button-cancel>
                    @endif
                </x-form-actions>
            </div>
        </x-form>

    </div>
</div>

<script>
    $(document).ready(function () {

        let defaultImage = '';
        let lastIndex = 0;

        Dropzone.autoDiscover = false;
        //Dropzone class
        productDropzone = new Dropzone("div#file-upload-dropzone-product", {
            dictDefaultMessage: "{{ __('app.dragDrop') }}",
            url: "{{ route('product-files.store') }}",
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            paramName: "file",
            maxFilesize: DROPZONE_MAX_FILESIZE,
            maxFiles: DROPZONE_MAX_FILES,
            autoProcessQueue: false,
            uploadMultiple: true,
            addRemoveLinks: true,
            parallelUploads: DROPZONE_MAX_FILES,
            acceptedFiles: 'image/*',
            init: function () {
                productDropzone = this;
            }
        });
        productDropzone.on('sending', function (file, xhr, formData) {
            const productID = $('#hiddenProductId').val();
            formData.append('product_id', productID);
            formData.append('default_image', defaultImage);
            $.easyBlockUI();
        });
        productDropzone.on('uploadprogress', function () {
            $.easyBlockUI();
        });
        productDropzone.on('queuecomplete', function () {
            window.location.href = '{{ route("products.index") }}';
        });
        productDropzone.on('removedfile', function () {
            var grp = $('div#file-upload-dropzone').closest(".form-group");
            var label = $('div#file-upload-box').siblings("label");
            $(grp).removeClass("has-error");
            $(label).removeClass("is-invalid");
        });
        productDropzone.on('error', function (file, message) {
            productDropzone.removeFile(file);
            var grp = $('div#file-upload-dropzone').closest(".form-group");
            var label = $('div#file-upload-box').siblings("label");
            $(grp).find(".help-block").remove();
            var helpBlockContainer = $(grp);

            if (helpBlockContainer.length == 0) {
                helpBlockContainer = $(grp);
            }

            helpBlockContainer.append('<div class="help-block invalid-feedback">' + message + '</div>');
            $(grp).addClass("has-error");
            $(label).addClass("is-invalid");

        });
        productDropzone.on('addedfile', function (file) {
            lastIndex++;

            const div = document.createElement('div');
            div.className = 'form-check-inline custom-control custom-radio mt-2 mr-3';
            const input = document.createElement('input');
            input.className = 'custom-control-input';
            input.type = 'radio';
            input.name = 'default_image';
            input.id = 'default-image-' + lastIndex;
            input.value = file.name;
            if (lastIndex == 1) {
                input.checked = true;
            }
            div.appendChild(input);

            var label = document.createElement('label');
            label.className = 'custom-control-label pt-1 cursor-pointer';
            label.innerHTML = "@lang('modules.makeDefaultImage')";
            label.htmlFor = 'default-image-' + lastIndex;
            div.appendChild(label);

            file.previewTemplate.appendChild(div);
        });

        $('#product_category_id').change(function (e) {
            let categoryId = $(this).val();
            let url = "{{ route('get_product_sub_categories', ':id') }}";

            url = (categoryId) ? url.replace(':id', categoryId) : url.replace(':id', null);

            $.easyAjax({
                url: url,
                type: "GET",
                success: function (response) {
                    if (response.status == 'success') {
                        var options = [];
                        var rData;
                        rData = response.data;
                        $.each(rData, function (index, value) {
                            var selectData;
                            selectData = '<option value="' + value.id + '">' + value
                                .category_name + '</option>';
                            options.push(selectData);
                        });

                        $('#sub_category_id').html('<option value="">--</option>' + options);
                        $('#sub_category_id').selectpicker('refresh');
                    }
                }
            })

            @if(\Modules\Inventory\Entities\InventorySetting::isFeatureEnabled('enable_category_attributes'))
            $.easyAjax({
                url: "{{ route('product-attributes.by_category') }}",
                type: "GET",
                data: { category_id: id },
                success: function (response) {
                    var container = $('#category-attributes-container');
                    container.empty();
                    if (response.status === 'success' && response.attributes && response.attributes.length > 0) {
                        response.attributes.forEach(function (attr) {
                            var opts = '<option value="">--</option>';
                            (attr.values || []).forEach(function (v) {
                                opts += '<option value="' + v.id + '">' + v.value + '</option>';
                            });
                            var canAddAttr = {{ (in_array('admin', user_roles()) || user()->permission('manage_product_attributes') != 'none') ? 'true' : 'false' }};
                            var addBtn = canAddAttr ? '<div class="input-group-append"><button type="button" class="btn btn-outline-secondary border-grey inline-add-attr-val" data-attr-id="' + attr.id + '" data-attr-name="' + attr.name + '">+</button></div>' : '';
                            container.append(
                                '<div class="col-lg-4 col-md-6 mb-3">' +
                                '<label class="f-14 text-dark-grey mb-12 mt-3">' + attr.name + '</label>' +
                                '<div class="input-group">' +
                                '<select class="form-control select-picker" id="attr_select_' + attr.id + '" name="attributes[' + attr.id + ']" data-live-search="true">' + opts + '</select>' +
                                addBtn +
                                '</div></div>'
                            );
                        });
                        container.find('.select-picker').selectpicker('refresh');
                    }
                }
            });
            @endif
        });

        $(document).on('change', '#unit_type_id', function () {
            var baseText = $(this).find('option:selected').text().trim() || 'Base Unit';
            $('#uom-base-unit-label').text(baseText);
        });
        $('#unit_type_id').trigger('change');

        $(document).on('click', '.inline-add-attr-val', function () {
            var attrId = $(this).data('attr-id');
            var attrName = $(this).data('attr-name');
            Swal.fire({
                title: 'Add ' + attrName + ' Value',
                input: 'text',
                inputPlaceholder: 'Enter value...',
                showCancelButton: true,
                confirmButtonText: 'Add'
            }).then(function (result) {
                if (result.isConfirmed && result.value) {
                    $.easyAjax({
                        url: "{{ url('account/product-attributes') }}/" + attrId + "/values",
                        type: "POST",
                        blockUI: true,
                        data: { _token: "{{ csrf_token() }}", value: result.value },
                        success: function (res) {
                            if (res.status === 'success' && res.value) {
                                var sel = $('#attr_select_' + attrId);
                                sel.append('<option value="' + res.value.id + '" selected>' + res.value.value + '</option>');
                                sel.selectpicker('refresh');
                            }
                        }
                    });
                }
            });
        });

        $('#save-more-product').click(function () {

            $('#add_more').val(true);

            const url = "{{ route('products.store') }}";
            var data = $('#save-product-form').serialize();

            saveProduct(data, url, "#save-more-product");

        });

        $('#save-product').click(function() {

            const url = "{{ route('products.store') }}";
            var data = $('#save-product-form').serialize();

            saveProduct(data, url, "#save-product");

        });

        function saveProduct(data, url, buttonSelector) {
            $.easyAjax({
                url: url,
                container: '#save-product-form',
                type: "POST",
                disableButton: true,
                blockUI: true,
                buttonSelector: buttonSelector,
                file: true,
                data: data,
                success: function(response) {
                    if (productDropzone.getQueuedFiles().length > 0) {
                        productID = response.productID
                        defaultImage = response.defaultImage;
                        $('#hiddenProductId').val(productID);
                        productDropzone.processQueue();
                    }
                    else if(response.add_more == true) {

                        var right_modal_content = $.trim($(RIGHT_MODAL_CONTENT).html());

                        if(right_modal_content.length) {

                            $(RIGHT_MODAL_CONTENT).html(response.html.html);
                            $('#add_more').val(false);
                        }
                        else {

                            $('.content-wrapper').html(response.html.html);
                            init('.content-wrapper');
                            $('#add_more').val(false);
                        }
                    }

                    else{
                        if (response.redirectUrl == 'no') {
                            if (typeof getProductOptions === 'function') { getProductOptions(response); }
                            if (typeof closeTaskDetail === 'function') { closeTaskDetail(); }
                        } else if ($(MODAL_XL).hasClass('show')) {
                            $(MODAL_XL).modal('hide');
                            window.location.reload();
                        } else {
                            window.location.href = response.redirectUrl;
                        }
                    }

                    if (typeof showTable !== 'undefined' && typeof showTable === 'function') {
                            showTable();
                    }

                }
            });
        }


        function getProductOptions() {
            $.easyAjax({
                url: "{{ route('products.options') }}",
                type: "GET",
                success: function (response) {
                    $('#add-products').html(response.products);
                    $('#add-products').val('');
                    $('#add-products').selectpicker('refresh');
                }
            })
        }


        $('#add-category').click(function () {
            const url = "{{ route('productCategory.create') }}";
            $(MODAL_LG + ' ' + MODAL_HEADING).html('...');
            $.ajaxModal(MODAL_LG, url);
        })

        $('#add-sub-category').click(function () {
            const url = "{{ route('productSubCategory.create') }}";
            $(MODAL_LG + ' ' + MODAL_HEADING).html('...');
            $.ajaxModal(MODAL_LG, url);
        });

        $('#add-tax').click(function () {
            const url = "{{ route('taxes.create') }}";
            $(MODAL_LG + ' ' + MODAL_HEADING).html('...');
            $.ajaxModal(MODAL_LG, url);
        });

        $('#add-brand').click(function () {
            const url = "{{ route('productBrand.create') }}";
            $(MODAL_LG + ' ' + MODAL_HEADING).html('...');
            $.ajaxModal(MODAL_LG, url);
        });

        $('#add-unit-type').click(function () {
            const url = "{{ route('productUnitType.create') }}";
            $(MODAL_LG + ' ' + MODAL_HEADING).html('...');
            $.ajaxModal(MODAL_LG, url);
        });

        $('#add-condition').click(function () {
            const url = "{{ route('productCondition.create') }}";
            $(MODAL_LG + ' ' + MODAL_HEADING).html('...');
            $.ajaxModal(MODAL_LG, url);
        });

        init(RIGHT_MODAL);

        $('#downloadable').change(function () {
            if ($(this).is(':checked')) {
                $('.downloadable').removeClass('d-none');
            } else {
                $('.downloadable').addClass('d-none');
            }
        });
    });
</script>
```

---

## 5. Preliminary Issues Spotted (Please Verify & Expand in Your Audit)
1. **`resources/views/products/ajax/create.blade.php`:** In `#product_category_id` change handler, AJAX passes `data: { category_id: id }` where `id` is undefined (variable is `categoryId`). Also `#sub_category_id` change does not re-fetch sub-category attributes.
2. **`app/Http/Controllers/ProductController.php`:**
   - `store()` never persists submitted `attributes[...]` into `product_variant_attributes`.
   - `update()` does not update `item_type`, `track_inventory`, `purchase_price`, `product_code`, or `attributes[...]`.
   - `addCartItem()` has an accidental copy-pasted `uom_conversions` block running on `$product` (which is an `OrderCart` model, not `Product`).
   - `allProductOption()` does not filter out template products (`->nonTemplate()`).
3. **Variant Generation Wiring Missing:** `ProductVariantGeneratorService::generate()` exists, but there is no controller endpoint, route, or Blade UI to create templates/variants, nor a `variantAttributes()` relationship on `Product.php`, nor `edit.blade.php` / `show.blade.php` support for attributes/variants/item_type/purchase_price/UoM.
4. **`Modules/Inventory/Services/StockManagerService.php`:** `addStock()` has a duplicate `Product::find($productId)` + duplicate `is_template` check (first throws wrong message `"cannot be issued directly"` instead of `"cannot be stocked directly"`).
5. **`Modules/Inventory/Resources/views/attributes/index.blade.php`:** Mapping form only has `category_id` dropdown; `sub_category_id` is passed from controller but not shown in the UI.
6. **`ProductSkuService` vs `Product::booted()`:** Both generate `PRD-XXXXX` SKUs, and `Product::booted()` uses `max('id') + 1` without uniqueness loop (collision risk during bulk seeding if `product_code` is empty).
