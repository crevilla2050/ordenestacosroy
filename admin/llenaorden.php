<?php
session_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once 'db.php';
require_once 'functions.php';

global $pdo;
$conn = $pdo;

if (isset($_GET['order_id'])) {
    $orderId = intval($_GET['order_id']);
    $_SESSION['order_id'] = $orderId;
} elseif (isset($_POST['order_id'])) {
    $orderId = intval($_POST['order_id']);
    $_SESSION['order_id'] = $orderId;
} elseif (!isset($_SESSION['order_id'])) {
    $_SESSION['order_id'] = 1;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_SESSION['order_id']) && !empty($_SESSION['order_id'])) {
        header('Location: main.php?order_id=' . intval($_SESSION['order_id']));
        exit;
    } else {
        header('Location: main.php');
        exit;
    }
}

function getCategoryProductTree($pdo) {
    $stmt = $pdo->prepare("SELECT id_categoria, chr_nombre_cat FROM tbl_categorias WHERE bit_activo = 1 ORDER BY fl_orden");
    $stmt->execute();
    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $tree = [];
    foreach ($categories as $cat) {
        $stmtProd = $pdo->prepare("SELECT ID, Producto FROM vw_products_catprecio WHERE CatID = ? AND Activo = 1 and IDTipo = 1 ORDER BY Ordenar");
        $stmtProd->execute([$cat['id_categoria']]);
        $products = $stmtProd->fetchAll(PDO::FETCH_ASSOC);

        $children = [];
        foreach ($products as $prod) {
            $children[] = [
                'text' => $prod['Producto'],
                'id' => $prod['ID'],
                'icon' => 'bi bi-box-seam',
                'selectable' => true
            ];
        }

        $tree[] = [
            'text' => $cat['chr_nombre_cat'],
            'nodes' => $children,
            'selectable' => false,
            'state' => ['expanded' => false]
        ];
    }
    return json_encode($tree);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Modificar Order</title>

<!-- Bootstrap CSS -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />

<!-- Bootstrap Treeview CSS -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap-treeview@1.2.0/dist/bootstrap-treeview.min.css" rel="stylesheet" />

<!-- Custom CSS -->
<link href="assets/css/custom.css" rel="stylesheet" />

<style>
  body {
    font-family: Arial, sans-serif;
    margin: 10px;
  }
  .header-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
  }
  .header-bar h1 {
    font-size: 1.5rem;
    margin: 0;
  }
  .main-content {
    display: flex;
    flex-direction: row;
    gap: 15px;
  }
  @media (max-width: 991px) {
    .main-content {
      flex-direction: column;
    }
  }
  .product-section, .order-section {
    border: 1px solid #ccc;
    border-radius: 6px;
    padding: 15px;
    background-color: #fff;
    flex: 1 1 50%;
    display: flex;
    flex-direction: column;
    max-height: 80vh;
    overflow-y: auto;
  }
  .product-section {
    max-width: 400px;
  }
  .product-list {
    flex: 1 1 auto;
    overflow-y: auto;
    border: 1px solid #ddd;
    margin-bottom: 10px;
  }
  .quantity-input-group {
    display: flex;
    align-items: center;
    margin-bottom: 15px;
  }
  .quantity-input-group label {
    margin-right: 10px;
  }
  .quantity-input-group input[type="number"] {
    width: 70px;
    text-align: center;
    font-size: 1rem;
    padding: 5px;
  }
  .quantity-input-group button {
    padding: 5px 10px;
    font-size: 1rem;
  }
  .order-list {
    flex-grow: 1;
    overflow-y: auto;
  }
  .order-item-card {
    border: 1px solid #ddd;
    border-radius: 6px;
    padding: 10px;
    margin-bottom: 10px;
    background-color: #f9f9f9;
    display: flex;
    justify-content: space-between;
    align-items: center;
  }
  .order-item-info {
    flex-grow: 1;
  }
  .order-item-name {
    font-weight: 600;
    margin-bottom: 4px;
  }
  .order-item-variants {
    font-size: 0.85rem;
    color: #555;
  }
  .order-item-quantity {
    font-size: 1.1rem;
    margin-right: 15px;
  }
  .btn-remove-item {
    flex-shrink: 0;
  }
  .action-buttons {
    margin-top: 10px;
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
  }
  .action-buttons button {
    flex: 1 1 auto;
    min-width: 120px;
    font-size: 1rem;
    padding: 8px 12px;
  }
</style>

<!-- jQuery -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<!-- Bootstrap JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<!-- Bootstrap Treeview JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap-treeview@1.2.0/dist/bootstrap-treeview.min.js"></script>

</head>
<body>

<div class="header-bar">
  <h1>Llenar Orden #<?php echo htmlspecialchars($orderId ?? ''); ?></h1>
  <button id="btnBack" class="btn btn-secondary btn-sm">Regresar</button>
</div>

<div class="main-content">
  <section class="product-section">
    <div class="product-list" id="productList">
      <div id="productTree"></div>
    </div>
    <div id="variantsArea">
      <div id="variantColumns" style="display: flex; gap: 10px;">
        <div id="variantColumn1" style="flex: 1;"></div>
        <div id="variantColumn2" style="flex: 1;"></div>
        <div id="variantColumn3" style="flex: 1;"></div>
        <div id="variantColumn4" style="flex: 1;"></div>
      </div>
      <div id="selectedQuantityLabel" class="mt-2 fw-bold"></div>
    </div>
  </section>

  <div class="quantity-action-container" style="margin-top: 10px; display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
    <div class="quantity-input-group" style="flex: 1 1 auto; display: flex; align-items: center; gap: 5px;">
      <label for="quantityInput" style="margin-bottom: 0;">Cantidad:</label>
      <button id="quantityDecrement" class="btn btn-outline-secondary btn-sm">-</button>
      <input type="number" id="quantityInput" value="1" min="1" max="99" style="width: 70px; text-align: center; font-size: 1rem; padding: 5px;" />
      <button id="quantityIncrement" class="btn btn-outline-secondary btn-sm">+</button>
    </div>

    <div class="action-buttons" style="flex: 1 1 auto; display: flex; gap: 5px; flex-wrap: wrap; justify-content: flex-end;">
      <button id="btnEliminar" class="btn btn-danger btn-sm" disabled style="min-width: 90px;">Eliminar</button>
      <button id="btnAgregar" class="btn btn-primary btn-sm" disabled style="min-width: 90px;">Agregar</button>
      <button id="btnOK" class="btn btn-success btn-sm" style="min-width: 90px;">Salir y Guardar</button>
      <button id="btnImprimir" class="btn btn-secondary btn-sm" style="min-width: 90px;">Imprimir</button>
    </div>
  </div>

  <section class="order-section">
    <h2>Resumen de Orden</h2>
    <div class="order-list" id="orderList" aria-live="polite" aria-relevant="additions removals">
      <!-- Order items will be displayed here -->
    </div>
  </section>
</div>

<script>
$(document).ready(function() {
  let quantity = 1;
  let selectedProductId = null;
  let selectedProductName = '';
  let selectedOrderItemId = null;

  const productTree = $('#productTree');
  const quantityInput = $('#quantityInput');
  const quantityIncrement = $('#quantityIncrement');
  const quantityDecrement = $('#quantityDecrement');
  const orderList = $('#orderList');
  const btnAgregar = $('#btnAgregar');
  const btnEliminar = $('#btnEliminar');
  const btnOK = $('#btnOK');
  const btnImprimir = $('#btnImprimir');
  const btnBack = $('#btnBack');

  // Initialize the product treeview
  function loadProductTree() {
    productTree.treeview({
      data: <?php echo getCategoryProductTree($pdo); ?>,
      levels: 1,
      onNodeSelected: function(event, node) {
        if (node.selectable) {
          selectedProductId = node.id;
          selectedProductName = node.text;
          btnAgregar.prop('disabled', false);

          // Load variants for selected product
          fetch('actions.php', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: new URLSearchParams({
              action: 'getVariants',
              productId: node.id
            })
          })
          .then(response => response.json())
          .then(data => {
            const columns = [
              document.getElementById('variantColumn1'),
              document.getElementById('variantColumn2'),
              document.getElementById('variantColumn3'),
              document.getElementById('variantColumn4')
            ];
            columns.forEach(col => col.innerHTML = '');
            if (!data || data.length === 0) {
              return;
            }
            const uniqueVariants = [];
            const seenVariantIds = new Set();
            data.forEach(variant => {
              if (!seenVariantIds.has(variant['ID Variante'])) {
                seenVariantIds.add(variant['ID Variante']);
                uniqueVariants.push(variant);
              }
            });
            uniqueVariants.forEach((variant, index) => {
              const checkbox = document.createElement('input');
              checkbox.type = 'checkbox';
              checkbox.id = 'variant_' + variant['ID Variante'];
              checkbox.value = variant['ID Variante'];
              checkbox.name = 'variants';
              const label = document.createElement('label');
              label.htmlFor = checkbox.id;
              label.textContent = variant['Variante'];
              const container = document.createElement('div');
              container.style.marginBottom = '5px';
              container.appendChild(checkbox);
              container.appendChild(label);
              if (index < 5) {
                columns[0].appendChild(container);
              } else if (index < 10) {
                columns[1].appendChild(container);
              } else if (index < 15) {
                columns[2].appendChild(container);
              } else {
                columns[3].appendChild(container);
              }
            });
          })
          .catch(() => {
            alert('Error loading variants.');
          });
        }
      }
    });
  }

  // Quantity increment/decrement handlers
  quantityIncrement.on('click', () => {
    let val = parseInt(quantityInput.val()) || 1;
    if (val < 99) {
      quantityInput.val(val + 1).trigger('change');
    }
  });
  quantityDecrement.on('click', () => {
    let val = parseInt(quantityInput.val()) || 1;
    if (val > 1) {
      quantityInput.val(val - 1).trigger('change');
    }
  });
  quantityInput.on('change', () => {
    let val = parseInt(quantityInput.val());
    if (isNaN(val) || val < 1) {
      val = 1;
    } else if (val > 99) {
      val = 99;
    }
    quantityInput.val(val);
    quantity = val;
  });

  // Load order items
  function loadOrderItems() {
    fetch('actions.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded',
      },
      body: new URLSearchParams({
        action: 'getOrderItems',
        orderId: <?php echo json_encode($_SESSION['order_id']); ?>
      })
    })
    .then(response => {
      if (response.redirected) {
        alert('Session expired or not authenticated. Please log in again.');
        window.location.href = response.url;
        return [];
      }
      return response.json();
    })
    .then(data => {
      orderList.empty();
      if (!data || data.length === 0) {
        orderList.append('<p>No hay productos en la orden.</p>');
        btnEliminar.prop('disabled', true);
        selectedOrderItemId = null;
        return;
      }
      data.forEach(item => {
        const orderItem = $('<div class="order-item-card" tabindex="0" role="button" aria-pressed="false"></div>');
        orderItem.data('itemId', item.id_prod_x_orden);
        orderItem.append('<div class="order-item-info"><div class="order-item-name">' + item.producto + '</div><div class="order-item-variants">' + (item.variants ? item.variants.join(', ') : '') + '</div></div>');
        orderItem.append('<div class="order-item-quantity">x' + item.int_cantidad + '</div>');
        const removeBtn = $('<button class="btn btn-sm btn-danger btn-remove-item" aria-label="Eliminar ' + item.producto + '">X</button>');
        orderItem.append(removeBtn);
        orderList.append(orderItem);
      });
      btnEliminar.prop('disabled', true);
      selectedOrderItemId = null;
    })
    .catch(() => {
      alert('Error al cargar los productos de la orden.');
    });
  }

  // Product selection enables Add button
  productTree.on('nodeSelected', function(event, node) {
    if (node.selectable) {
      selectedProductId = node.id;
      selectedProductName = node.text;
      btnAgregar.prop('disabled', false);
    }
  });

  // Add item to order
  btnAgregar.on('click', () => {
    if (!selectedProductId) {
      alert('Seleccione un producto para agregar.');
      return;
    }
    if (quantity < 1) {
      alert('Indique una cantidad válida.');
      return;
    }
    if (!<?php echo json_encode(isset($_SESSION['order_id']) && $_SESSION['order_id'] > 0); ?>) {
      alert('No hay una orden activa. Por favor, seleccione o cree una orden primero.');
      return;
    }

    // Collect selected variants
    const selectedVariants = [];
    document.querySelectorAll('input[name="variants"]:checked').forEach(checkbox => {
      selectedVariants.push(checkbox.value);
    });

    // Send addItem request
    fetch('actions.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
      },
      body: JSON.stringify({
        action: 'addItem',
        orderId: <?php echo json_encode($_SESSION['order_id']); ?>,
        productId: selectedProductId,
        quantity: quantity,
        variants: selectedVariants
      })
    })
    .then(response => {
      if (response.redirected) {
        alert('Session expired or not authenticated. Please log in again.');
        window.location.href = response.url;
        return;
      }
      return response.json();
    })
    .then(data => {
      if (data && data.success) {
        loadOrderItems();
        btnAgregar.prop('disabled', true);
        selectedProductId = null;
        selectedProductName = '';
        // Clear variants selection
        document.querySelectorAll('input[name="variants"]').forEach(cb => cb.checked = false);
      } else {
        alert('Error al agregar el producto: ' + (data.error || 'Error desconocido'));
      }
    })
    .catch(() => {
      alert('Error al agregar el producto.');
    });
  });

  // Order item selection and removal
  orderList.on('click', '.order-item-card', function() {
    orderList.children().removeClass('selected');
    $(this).addClass('selected');
    selectedOrderItemId = $(this).data('itemId');
    btnEliminar.prop('disabled', false);
  });

  orderList.on('click', '.btn-remove-item', function(e) {
    e.stopPropagation();
    const itemCard = $(this).closest('.order-item-card');
    const itemId = itemCard.data('itemId');
    if (!itemId) return;

    $.ajax({
      url: 'actions.php',
      method: 'POST',
      data: { action: 'deleteItem', itemId: itemId },
      success: function(data) {
        if (data && data.success) {
          loadOrderItems();
          btnEliminar.prop('disabled', true);
          selectedOrderItemId = null;
        } else {
          alert('Error al eliminar el producto.');
        }
      },
      error: function() {
        alert('Error al eliminar el producto.');
      }
    });
  });

  // Delete button click
  btnEliminar.on('click', function() {
    if (!selectedOrderItemId) {
      alert('Seleccione un producto para eliminar.');
      return;
    }
    $.ajax({
      url: 'actions.php',
      method: 'POST',
      data: { action: 'deleteItem', itemId: selectedOrderItemId },
      success: function(data) {
        if (data && data.success) {
          loadOrderItems();
          btnEliminar.prop('disabled', true);
          selectedOrderItemId = null;
        } else {
          alert('Error al eliminar el producto.');
        }
      },
      error: function() {
        alert('Error al eliminar el producto.');
      }
    });
  });

  // Save and exit button
  btnOK.on('click', function() {
    const orderId = <?php echo json_encode($orderId ?? ''); ?>;
    if (orderId) {
      window.location.href = 'main.php?order_id=' + encodeURIComponent(orderId);
    } else {
      window.location.href = 'main.php';
    }
  });

  // Print button
  btnImprimir.on('click', function() {
    const orderId = <?php echo json_encode($_SESSION['order_id']); ?>;
    if (!orderId) {
      alert('No hay una orden activa para imprimir.');
      return;
    }
    // Open print_order_elements.php instead of print_order.php
    window.open('print_order_elements.php?order_id=' + encodeURIComponent(orderId) + '&price_type=1', '_blank');
  });

  // Back button
  btnBack.on('click', function() {
    window.location.href = 'main.php';
  });

  // Initial load
  loadProductTree();
  loadOrderItems();
});
</script>

<div class="variants" id="variantsArea" style="margin-top: 10px; border: 1px solid #ddd; padding: 5px; min-height: 80px;">
  <div id="variantColumns" style="display: flex; gap: 10px;">
    <div id="variantColumn1" style="flex: 1;"></div>
    <div id="variantColumn2" style="flex: 1;"></div>
    <div id="variantColumn3" style="flex: 1;"></div>
    <div id="variantColumn4" style="flex: 1;"></div>
  </div>
  <div id="selectedQuantityLabel" class="mt-2 fw-bold"></div>
</div>

</body>
</html>
