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
        $stmtProd = $pdo->prepare("SELECT id_producto AS ID, chr_nombre_prod AS Producto, precio_actual AS precio_actual FROM vw_productos_con_precio WHERE id_categoria = ? AND int_activo = 1 ORDER BY id_producto");
        $stmtProd->execute([$cat['id_categoria']]);
        $products = $stmtProd->fetchAll(PDO::FETCH_ASSOC);

        $children = [];
        foreach ($products as $prod) {
            $priceFormatted = '$' . number_format($prod['precio_actual'], 2);
            $children[] = [
                'text' => '<div style="display:flex; justify-content: space-between;">' .
                          '<span style="text-align:left;">' . $prod['ID'] . ' - ' . htmlspecialchars($prod['Producto']) . '</span>' .
                          '<span style="text-align:right;">' . $priceFormatted . '</span>' .
                          '</div>',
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

<!-- Bootstrap Icons -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet" />

<!-- Bootstrap Treeview CSS -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap-treeview@1.2.0/dist/bootstrap-treeview.min.css" rel="stylesheet" />

<!-- Custom CSS -->
<link href="assets/css/custom.css" rel="stylesheet" />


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

<div class="main-content" style="height: 100vh; display: flex; flex-direction: row; gap: 15px;">
  <section class="product-section" style="flex: 1 1 40%; display: flex; flex-direction: column; gap: 10px;">
      <div class="product-list" id="productList" style="flex: 1 1 auto; overflow-y: auto; border: 1px solid #ccc; border-radius: 6px; background-color: var(--timberwolf);">
        <pre id="debugTreeData" style="display:none; white-space: pre-wrap; word-wrap: break-word; max-height: 200px; overflow-y: auto; background: #eee; padding: 10px; border-radius: 6px; margin-bottom: 10px;"></pre>
        <div id="productTree"></div>
      </div>
    <div id="variantsArea" style="flex: 1 1 auto; border: 1px solid #ccc; border-radius: 6px; padding: 10px; background-color: var(--timberwolf); overflow-y: auto;">
      <div id="variantColumns" style="display: flex; gap: 10px;">
        <div id="variantColumn1" style="flex: 1; display: flex; flex-direction: column; gap: 5px;"></div>
        <div id="variantColumn2" style="flex: 1; display: flex; flex-direction: column; gap: 5px;"></div>
        <div id="variantColumn3" style="flex: 1; display: flex; flex-direction: column; gap: 5px;"></div>
        <div id="variantColumn4" style="flex: 1; display: flex; flex-direction: column; gap: 5px;"></div>
      </div>
      <div id="selectedQuantityLabel" class="mt-2 fw-bold"></div>
    </div>
  </section>

  <section class="quantity-section" style="flex: 1 1 20%; display: flex; flex-direction: column; gap: 10px; justify-content: center; align-items: center; border: 1px solid #ccc; border-radius: 6px; background-color: var(--timberwolf); padding: 10px;">
    <div class="search-product-container" style="width: 100%; margin-bottom: 10px;">
      <label for="searchProductId" class="form-label">Buscar Producto por ID:</label>
      <div style="display: flex; gap: 5px;">
        <input type="number" id="searchProductId" class="form-control" placeholder="Ingrese ID del producto" min="1" />
        <button id="btnSearchProduct" class="btn btn-primary">Buscar</button>
      </div>
      <div id="searchResult" style="margin-top: 10px; min-height: 40px; background: #fff; border: 1px solid #ccc; border-radius: 4px; padding: 5px;"></div>
    </div>
    <div class="quantity-action-container" style="display: flex; flex-direction: column; gap: 10px; align-items: center; width: 100%;">
      <div class="quantity-input-group" style="display: flex; align-items: center; gap: 5px; justify-content: center; width: 100%;">
        <label for="quantityInput" style="margin-bottom: 0;">Cantidad:</label>
        <button id="quantityDecrement" class="btn btn-outline-secondary btn-sm">-</button>
        <input type="number" id="quantityInput" value="1" min="1" max="99" style="width: 70px; text-align: center; font-size: 32px; padding: 5px;" />
        <button id="quantityIncrement" class="btn btn-outline-secondary btn-sm">+</button>
      </div>
      <div class="top-button-group" style="display: flex; gap: 5px; flex-wrap: wrap; justify-content: center; width: 100%;">
        <button id="btnAgregar" class="btn btn-primary btn-sm" disabled style="min-width: 90px;">Agregar</button>
      </div>
    </div>
  </section>

  <section class="order-section" style="flex: 1 1 40%; border: 1px solid #ccc; border-radius: 6px; padding: 15px; background-color: var(--timberwolf); overflow-y: auto;">
    <h2>Resumen de Orden</h2>
    <div class="order-list" id="orderList" aria-live="polite" aria-relevant="additions removals" style="max-height: 80vh; overflow-y: auto;">
      <!-- Order items will be displayed here -->
    </div>
</section>
  <div class="bottom-button-group" style="
  position: fixed;
  bottom: 10px;
  right: 10px;
  display: flex;
  gap: 10px;
  justify-content: flex-end;
  background: var(--timberwolf);
  padding: 10px 15px;
  border: 1px solid var(--dartmouth-green);
  border-radius: 6px;
  box-shadow: 0 0 10px rgba(0,0,0,0.1);
  z-index: 1000;
  width: max-content;
">
  <button id="btnOK" class="btn btn-success btn-sm" style="min-width: 90px;">Salir y Guardar</button>
  <button id="btnImprimir" class="btn btn-secondary btn-sm" style="min-width: 90px;">Imprimir</button>
</div>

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
  const btnOK = $('#btnOK');
  const btnImprimir = $('#btnImprimir');
  const btnBack = $('#btnBack');

  // Initialize the product treeview
  function loadProductTree() {
    const treeData = <?php echo getCategoryProductTree($pdo); ?>;
    document.getElementById('debugTreeData').textContent = JSON.stringify(treeData, null, 2);
    productTree.treeview({
      data: treeData,
      levels: 1,
      showTags: true,
      enableLinks: true,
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
      val++;
      quantityInput.val(val).trigger('change');
    }
  });
  quantityDecrement.on('click', () => {
    let val = parseInt(quantityInput.val()) || 1;
    if (val > 1) {
      val--;
      quantityInput.val(val).trigger('change');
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
      selectedOrderItemId = null;
      return;
    }
    data.forEach(item => {
      const orderItem = $('<div class="order-item-card" tabindex="0" role="button" aria-pressed="false"></div>');
      orderItem.data('itemId', item.id_prod_x_orden);
      orderItem.append(`
        <div class="order-item-row" style="display: flex; align-items: center; gap: 10px;">
          <div class="order-item-name" style="flex: 2 1 auto; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
            ${item.producto}
          </div>
          <div class="order-item-quantity" style="flex: 0 0 50px; text-align: center;">
            x${item.int_cantidad}
          </div>
          <button class="btn btn-sm btn-danger btn-remove-item" aria-label="Eliminar ${item.producto}" style="flex: 0 0 auto;">
            X
          </button>
        </div>
      `);
      orderList.append(orderItem);
    });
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
    // If product selected from treeview, use that, else use product from search
    let productIdToAdd = selectedProductId;
    if (!productIdToAdd) {
      // Try to get product ID from search input if Agregar was enabled by search
      const searchProductIdVal = $('#searchProductId').val().trim();
      if (searchProductIdVal && !isNaN(searchProductIdVal) && parseInt(searchProductIdVal) > 0) {
        productIdToAdd = parseInt(searchProductIdVal);
      }
    }

    if (!productIdToAdd) {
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
        productId: productIdToAdd,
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
        $('#searchProductId').val('');
        $('#searchResult').empty();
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

  // Search product by ID
  $('#btnSearchProduct').on('click', function() {
    const productId = $('#searchProductId').val().trim();
    const searchResult = $('#searchResult');
    searchResult.empty();
    $('#btnAgregar').prop('disabled', true);

    if (!productId || isNaN(productId) || parseInt(productId) <= 0) {
      searchResult.text('Por favor ingrese un ID de producto válido.');
      return;
    }

    // Fetch product by ID via AJAX
    $.ajax({
      url: 'actions.php',
      method: 'POST',
      data: {
        action: 'getProductById',
        productId: productId
      },
      dataType: 'json',
      success: function(data) {
        if (data && data.id_producto) {
          const priceFormatted = '$' + parseFloat(data.precio_actual).toFixed(2);
          searchResult.html(
            '<div><strong>ID:</strong> ' + data.id_producto + '</div>' +
            '<div><strong>Producto:</strong> ' + data.chr_nombre_prod + '</div>' +
            '<div><strong>Precio:</strong> ' + priceFormatted + '</div>'
          );
          // Enable the Agregar button and set selectedProductId and selectedProductName
          selectedProductId = data.id_producto;
          selectedProductName = data.chr_nombre_prod;
          $('#btnAgregar').prop('disabled', false);

          // Load variants for the found product
          fetch('actions.php', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: new URLSearchParams({
              action: 'getVariants',
              productId: selectedProductId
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
        } else {
          searchResult.text('Producto no encontrado.');
          selectedProductId = null;
          selectedProductName = '';
        }
      },
      error: function() {
        searchResult.text('Error al buscar el producto.');
        selectedProductId = null;
        selectedProductName = '';
      }
    });
  });
</script>

</body>
</html>
