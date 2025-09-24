-- Execute Database Fixes for Products Management
-- This script will create the necessary views to fix the pricing and display issues

-- Step 1: Create the new comprehensive view for all products
DROP VIEW IF EXISTS vw_productos_todos;

CREATE VIEW vw_productos_todos AS
SELECT 
    p.id_producto AS id,
    p.chr_nombre_prod AS nombre,
    p.chr_desc_prod AS descripcion,
    p.id_categoria,
    c.chr_nombre_cat AS categoria,
    p.int_activo AS activo,
    COALESCE(p.fl_ordenar, 0) AS fl_ordenar,
    COALESCE(pp.dbl_precio, 0.00) AS precio
FROM tbl_productos p
LEFT JOIN tbl_categorias c ON p.id_categoria = c.id_categoria
LEFT JOIN tbl_precios_productos pp ON p.id_producto = pp.id_producto 
    AND pp.id_precio = (
        SELECT id_precio 
        FROM tbl_precios_productos 
        WHERE id_producto = p.id_producto AND bit_activo = 1 
        ORDER BY dat_fecha_precio_activo DESC 
        LIMIT 1
    );

-- Step 2: Verify the view works correctly
SELECT COUNT(*) as total_products FROM vw_productos_todos;

-- Step 3: Check for any products without prices
SELECT 
    id, 
    nombre, 
    categoria, 
    precio, 
    activo,
    fl_ordenar
FROM vw_productos_todos 
WHERE precio = 0 
ORDER BY categoria, nombre;

-- Step 4: Check fl_ordenar values
SELECT 
    id, 
    nombre, 
    fl_ordenar,
    CASE 
        WHEN fl_ordenar = 0 THEN 'Needs attention'
        ELSE 'OK'
    END as status
FROM vw_productos_todos
ORDER BY fl_ordenar DESC, nombre;

-- Step 5: Sample data verification
SELECT 
    id,
    nombre,
    categoria,
    CONCAT('$', FORMAT(precio, 2)) as precio_formatted,
    CONCAT('$', FORMAT(costo, 2)) as costo_formatted,
    stock,
    CASE WHEN activo = 1 THEN 'Activo' ELSE 'Inactivo' END as estado,
    fl_ordenar
FROM vw_productos_todos
ORDER BY categoria, fl_ordenar, nombre
LIMIT 10;
