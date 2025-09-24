-- Fix the products view to properly handle all products and prices
-- This view will include both active and inactive products with proper pricing

DROP VIEW IF EXISTS vw_productos_completo;

CREATE VIEW vw_productos_completo AS
SELECT 
    p.id_producto AS id,
    p.chr_nombre_prod AS nombre,
    p.chr_desc_prod AS descripcion,
    p.chr_pic_prod_path AS imagen,
    p.id_categoria,
    c.chr_nombre_cat AS categoria,
    p.int_activo AS activo,
    COALESCE(p.fl_ordenar, 0) AS fl_ordenar,
    p.id_grupo_def,
    COALESCE(pp.dbl_precio, 0.00) AS precio,
    COALESCE(pp.dbl_precio, 0.00) AS precio_actual,
    COALESCE(p.fl_costo, 0.00) AS costo,
    COALESCE(p.int_stock, 0) AS stock,
    COALESCE(p.int_stock_minimo, 0) AS stock_minimo,
    COALESCE(p.chr_codigo, '') AS codigo,
    tp.chr_nombre_precio AS tipo_precio,
    pp.dat_fecha_precio_activo
FROM tbl_productos p
LEFT JOIN tbl_categorias c ON p.id_categoria = c.id_categoria
LEFT JOIN (
    SELECT 
        id_producto,
        dbl_precio,
        int_tipo_precio,
        dat_fecha_precio_activo,
        ROW_NUMBER() OVER (PARTITION BY id_producto ORDER BY dat_fecha_precio_activo DESC) as rn
    FROM tbl_precios_productos
    WHERE bit_activo = 1
) pp ON p.id_producto = pp.id_producto AND pp.rn = 1
LEFT JOIN tbl_tipos_precios tp ON pp.int_tipo_precio = tp.id_tipo_precio;

-- Also create a simpler view for basic product info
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
    COALESCE(pp.dbl_precio, 0.00) AS precio,
    COALESCE(p.fl_costo, 0.00) AS costo,
    COALESCE(p.int_stock, 0) AS stock,
    COALESCE(p.int_stock_minimo, 0) AS stock_minimo,
    COALESCE(p.chr_codigo, '') AS codigo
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
