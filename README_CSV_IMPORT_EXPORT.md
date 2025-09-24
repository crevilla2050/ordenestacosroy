# README_CSV_IMPORT_EXPORT_FIXED.md

# Tacos Roy POS CSV Import/Export Guide

## Overview
This guide describes how to export and import products using CSV files in the Tacos Roy POS system.

## Export Format
- **Delimiter**: TAB (`\t`)
- **Encoding**: UTF-8 with BOM for Excel compatibility
- **Columns**:
  1. ID_Producto
  2. Nombre_Producto
  3. Descripcion
  4. ID_Categoria
  5. Categoria
  6. Precio (format: 24,50)
  7. Estado_Activo (Activo/Inactivo)
  8. Orden_Visual

## Import Format
- **Delimiter**: TAB (`\t`)
- **Encoding**: UTF-8
- **Handling**: Tab-delimited with exact column order
- **Quoting**: Automatic removal of double quotes
- **Decimal**: Comma (,) as decimal separator

## Import Process
1. **Export**: Use `export_products_csv.php` to generate CSV
2. **Import**: Use `import_products_csv_fixed.php` for import
3. **Validation**: Automatic column order and data type checking

## Usage
```bash
# Export products
curl -X POST http://localhost/export_products_csv.php

# Import products
curl -X POST http://localhost/import_products_csv_fixed.php
```

## Example Data
```csv
25	"Tortilla adicional"	"Tortilla adicional"	1	"Extras"	24,50	"Activo"	0,00
36	"Tostada adicional"	"Tostada adicional"	1	"Extras"	24,50	"Activo"	0,00
```

## Troubleshooting
- **Format Issues**: Ensure tab-delimited format
- **Encoding**: UTF-8 with BOM for Excel
- **Decimal**: Comma (,) as decimal separator
- **Quoting**: Automatic removal of double quotes

## Troubleshooting
- **Format Issues**: Ensure tab-delimited format
- **Encoding**: UTF-8 with BOM for Excel
- **Decimal**: Comma (,) as decimal separator
- **Quoting**: Automatic removal of double quotes

## Troubleshooting
- **Format Issues**: Ensure tab-delimited format
- **Encoding**: UTF-8 with BOM for Excel
- **Decimal**: Comma (,) as decimal separator
- **Quoting**: Automatic removal of double quotes

## Troubleshooting
- **Format Issues**: Ensure tab-delimited format
- **Encoding**: UTF-8 with BOM for Excel
- **Decimal**: Comma (,) as decimal separator
- **Quoting**: Automatic removal of double quotes

## Troubleshooting
- **Format Issues**: Ensure tab-delimited format
- **Encoding**: UTF-8 with BOM for Excel
- **Decimal**: Comma (,) as decimal separator
- **Quoting**: Automatic removal of double quotes
