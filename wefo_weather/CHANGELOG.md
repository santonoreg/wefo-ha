# Changelog

## 1.0.4
- Orion look, to match the Home Assistant Orion theme: one dark theme (the light / dark switch is gone), slate-blue page, cyan accents and glowing cards.

## 1.0.3
- Removed the MET Norway / Yr provider (ECMWF data again over Greece). The forecast cache now follows the model list.

## 1.0.2
- Only models that are good for Greece are used: JMA, CMA GRAPES, BOM ACCESS, KNMI, DMI and MET Norway were removed.

## 1.0.1
- A Home Assistant elevation of 0 m (its default) is treated as "not set": the forecast then uses the terrain height of the weather model instead of correcting to sea level.

## 1.0.0
- First release: the WeFO forecast page and the climate history for the Home Assistant home location, as a sidebar panel.
