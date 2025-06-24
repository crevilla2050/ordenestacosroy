<?php
//ini_set('display_errors', 1);
//ini_set('display_startup_errors', 1);
//error_reporting(E_ALL);

session_start();

// Add no-cache headers to prevent browser caching and back button issues
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}


$error = '';
// llenaorden.php
// This page replicates the functionality and layout of FsAMProdsTodo Gambas class and form.

// Include necessary files for database connection and utilities
require_once 'db.php';
require_once 'functions.php';
// require_once 'actions.php'; // Removed to avoid session_start() conflicts and side effects

error_log('llenaorden.php loaded with GET parameters: ' . json_encode($_POST) . ' and SESSION order_id: ' . (isset($_SESSION['order_id']) ? $_SESSION['order_id'] : 'not set'));

if (isset($_GET['order_id'])) {
    $orderId = intval($_GET['order_id']);
    $_SESSION['order_id'] = $orderId;
} elseif (isset($_POST['order_id'])) {
    $orderId = intval($_POST['order_id']);
    $_SESSION['order_id'] = $orderId;
} elseif (isset($_GET['table_id']) && !isset($_SESSION['order_id'])) {
    // Removed the new order creation logic as per user request
    // Instead, just set session order_id to null or keep existing
    if (!isset($_SESSION['order_id'])) {
        $_SESSION['order_id'] = null;
    }
    error_log('No order_id provided, using session order_id: ' . (isset($_SESSION['order_id']) ? $_SESSION['order_id'] : 'not set'));
} elseif (!isset($_SESSION['order_id'])) {
    $_SESSION['order_id'] = 1; // Example order ID, replace with actual logic
}

// Fetch categories and products for product selection list
function getCategories() {
    global $conn;
    $stmt = $conn->prepare("SELECT * FROM tbl_categorias WHERE bit_activo = 1 ORDER BY fl_orden");
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function getProductsByCategory($categoryId) {
    global $conn;
    $stmt = $conn->prepare("SELECT * FROM vw_productos_con_precio WHERE id_categoria = ? AND int_activo = 1 and tipo_precio = 'Normal' ORDER BY fl_ordenar ");
    $stmt->execute([$categoryId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Connect to database
// Use the PDO instance from db.php
global $pdo;
$conn = $pdo;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Example: after saving or modifying order, redirect back to main.php with order_id
    if (isset($_SESSION['order_id']) && !empty($_SESSION['order_id'])) {
        header('Location: main.php?order_id=' . intval($_SESSION['order_id']));
        exit;
    } else {
        header('Location: main.php');
        exit;
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Llena Orden</title>

<!-- Bootstrap CSS -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />

<!-- Bootstrap Treeview CSS -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap-treeview@1.2.0/dist/bootstrap-treeview.min.css" rel="stylesheet" />

<style>
  body {
    font-family: Arial, sans-serif;
    margin: 10px;
  }
  .container {
    display: flex;
    flex-direction: row;
    gap: 10px;
  }
  .left-panel, .right-panel {
    border: 1px solid #ccc;
    padding: 10px;
    box-sizing: border-box;
  }
  .left-panel {
    flex: 1 1 40%;
    display: flex;
    flex-direction: column;
  }
  .right-panel {
    flex: 1 1 60%;
    display: flex;
    flex-direction: column;
  }
  .product-list {
    flex: 1 1 auto;
    overflow-y: auto;
    border: 1px solid #ddd;
    margin-bottom: 10px;
  }
  .quantity-buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
    padding: 10px 0 0 0; /* Added top padding for better spacing */
  }
  .quantity-buttons button {
    flex: 1 1 30%;
    padding: 8px;
    font-size: 16px;
  }
  table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 10px;
  }
  table th, table td {
    border: 1px solid #aaa;
    padding: 6px;
    text-align: left;
  }
  tr.selected {
    background-color: #cce5ff;
    color: #004085;
  }
  .variants {
    border: 1px solid #ddd;
    min-height: 80px;
    margin-bottom: 10px;
    padding: 5px;
  }
  .action-buttons {
    display: flex;
    gap: 10px;
  }
  .action-buttons button {
    padding: 8px 16px;
    font-size: 16px;
  }
</style>

<!-- jQuery (required for bootstrap-treeview) -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<!-- Bootstrap JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<!-- Bootstrap Treeview JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap-treeview@1.2.0/dist/bootstrap-treeview.min.js"></script>

</head>
<body>

<h1 class="mb-4">Llenar Orden #<?php echo htmlspecialchars($orderId ?? ''); ?></h1>

<div class="container">
  <div class="left-panel">
    <div class="product-list" id="productList">
      <!-- Product treeview will be loaded here -->
      <div id="productTree"></div>
    </div>
<?php
function getCategoryProductTree($pdo) {
    $stmt = $pdo->prepare("SELECT id_categoria, chr_nombre_cat FROM tbl_categorias WHERE bit_activo = 1 ORDER BY fl_orden");
    $stmt->execute();
    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $tree = [];
    foreach ($categories as $cat) {
        // Select product id explicitly along with other fields
        $stmtProd = $pdo->prepare("SELECT ID, Producto FROM vw_products_catprecio WHERE CatID = ? AND Activo = 1 and IDTipo = 1 ORDER BY Ordenar");
        $stmtProd->execute([$cat['id_categoria']]);
        $products = $stmtProd->fetchAll(PDO::FETCH_ASSOC);

        $children = [];
        foreach ($products as $prod) {
            $children[] = [
                'text' => $prod['Producto'],
                'id' => $prod['ID'],  // Use actual product id here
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
  </div>
  <div class="right-panel">
    <table id="orderTable">
      <thead>
        <tr>
          <th></th>
          <th>Cantidad</th>
          <th>Producto</th>
          <th>ID Prod.</th>
          <th>IDPO</th>
        </tr>
      </thead>
      <tbody>
        <!-- Order items will be added here -->
      </tbody>
    </table>
    <div class="action-buttons d-flex gap-2 mb-3">
      <button id="btnEliminar" class="btn btn-danger" disabled>Eliminar</button>
      <button id="btnAgregar" class="btn btn-primary" disabled>Agregar</button>
      <button id="btnOK" class="btn btn-success">Salir y Guardar</button>
      <button id="btnImprimir" class="btn btn-secondary">Imprimir</button>
    </div>
    <div class="quantity-buttons">
      <button data-qty="1" class="btn btn-outline-primary">1</button>
      <button data-qty="2" class="btn btn-outline-primary">2</button>
      <button data-qty="3" class="btn btn-outline-primary">3</button>
      <button data-qty="4" class="btn btn-outline-primary">4</button>
      <button data-qty="5" class="btn btn-outline-primary">5</button>
      <button data-qty="6" class="btn btn-outline-primary">6</button>
      <button data-qty="7" class="btn btn-outline-primary">7</button>
      <button data-qty="8" class="btn btn-outline-primary">8</button>
      <button data-qty="9" class="btn btn-outline-primary">9</button>
      <button data-qty="10+" class="btn btn-outline-primary">10+</button>
      <button data-qty="+" class="btn btn-outline-primary">+</button>
      <button data-qty="-" class="btn btn-outline-primary">-</button>
    </div>
    <div class="variants" id="variantsArea">
      <!-- Variants checkboxes will be loaded here -->
      <div id="variantColumns" style="display: flex; gap: 10px;">
        <div id="variantColumn1" style="flex: 1;"></div>
        <div id="variantColumn2" style="flex: 1;"></div>
        <div id="variantColumn3" style="flex: 1;"></div>
        <div id="variantColumn4" style="flex: 1;"></div>
      </div>
      <div id="selectedQuantityLabel" class="mt-2 fw-bold"></div>
    </div>
  </div>
</div>

<script>
$(document).ready(function() {
  let quantity = 0;
  const orderTable = document.getElementById('orderTable').getElementsByTagName('tbody')[0];
  const btnAgregar = document.getElementById('btnAgregar');
  const btnEliminar = document.getElementById('btnEliminar');
  const btnOK = document.getElementById('btnOK');

  btnOK.addEventListener('click', () => {
    const orderId = <?php echo json_encode($orderId ?? ''); ?>;
    if (orderId) {
      window.location.href = 'main.php?order_id=' + encodeURIComponent(orderId);
    } else {
      window.location.href = 'main.php';
    }
  });

  // Initialize the treeview with category and product data
  $('#productTree').treeview({
    data: <?php echo getCategoryProductTree($pdo); ?>,
    levels: 1,
    onNodeSelected: function(event, node) {
      if (node.selectable) {
        // Set selected product ID and name
        window.selectedProductId = node.id;
        window.selectedProductName = node.text;
        btnAgregar.disabled = false;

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
          console.log('Variants data received:', data);
          const columns = [
            document.getElementById('variantColumn1'),
            document.getElementById('variantColumn2'),
            document.getElementById('variantColumn3'),
            document.getElementById('variantColumn4')
          ];
          columns.forEach(col => col.innerHTML = '');
          if (!data || data.length === 0) {
            console.log('No variants found for this product.');
            return;
          }
          data.forEach((variant, index) => {
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.id = 'variant_' + variant.variant_id;
            checkbox.value = variant.variant_id;
            checkbox.name = 'variants';
            const label = document.createElement('label');
            label.htmlFor = checkbox.id;
            label.textContent = variant.variant_name;
            const container = document.createElement('div');
            container.style.marginBottom = '5px';
            container.appendChild(checkbox);
            container.appendChild(label);
            // Distribute checkboxes into columns similar to Gambas VBox logic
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
        .catch((error) => {
          console.error('Error loading variants:', error);
          alert('Error loading variants.');
        });
      }
    }
  });

  // Quantity buttons logic
  document.querySelectorAll('.quantity-buttons button').forEach(button => {
    button.addEventListener('click', () => {
      const val = button.getAttribute('data-qty');

      // Remove active class from all buttons
      document.querySelectorAll('.quantity-buttons button').forEach(btn => {
        btn.classList.remove('active');
      });

      // Add active class to the clicked button
      button.classList.add('active');

      if (val === '+') {
        quantity++;
      } else if (val === '-') {
        quantity = Math.max(0, quantity - 1);
      } else if (val === '10+') {
        quantity += 10;
      } else {
        quantity = parseInt(val);
      }

      // Update the label with the selected quantity
      const label = document.getElementById('selectedQuantityLabel');
      label.textContent = 'Cantidad seleccionada: ' + quantity;

      if (quantity > 0) {
        btnAgregar.disabled = false;
      } else {
        btnAgregar.disabled = true;
      }
    });
  });

  // Add item button click
  btnAgregar.addEventListener('click', () => {
    if (quantity <= 0) {
      alert('Indique cantidad por favor');
      return;
    }
    if (!window.selectedProductId) {
      alert('Seleccione un producto');
      return;
    }
    const productId = window.selectedProductId;
    const productName = window.selectedProductName;

    // Collect selected variants
    const selectedVariants = [];
    document.querySelectorAll('input[name="variants"]:checked').forEach(checkbox => {
      selectedVariants.push(checkbox.value);
    });

    // Send addItem request to server
    fetch('actions.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded',
      },
      body: new URLSearchParams({
        action: 'addItem',
        orderId: <?php echo json_encode($_SESSION['order_id']); ?>,
        productId: productId,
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
            // Add to order table
            const row = orderTable.insertRow();

            // Add radio button cell
            const selectCell = row.insertCell(0);
            const radio = document.createElement('input');
            radio.type = 'radio';
            radio.name = 'selectedItem';
            radio.value = data.itemId || productId; // Use returned item ID or fallback to productId
            selectCell.appendChild(radio);

            row.insertCell(1).textContent = quantity;
            row.insertCell(2).textContent = productName;
            row.insertCell(3).textContent = productId;
            row.insertCell(4).textContent = ''; // IDPO placeholder

            btnEliminar.disabled = false;
            // Clear variants selection
            document.querySelectorAll('input[name="variants"]').forEach(cb => cb.checked = false);
          } else {
            alert('Error al agregar el producto');
          }
        })
    .catch(() => alert('Error al agregar el producto'));
  });

  // Delete item button click
  btnEliminar.addEventListener('click', () => {
    const selectedRadio = document.querySelector('input[name="selectedItem"]:checked');
    if (selectedRadio) {
      const itemId = selectedRadio.value;
      fetch('actions.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: new URLSearchParams({
          action: 'deleteItem',
          itemId: itemId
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
          // Remove the row containing the selected radio button
          const row = selectedRadio.closest('tr');
          if (row) {
            row.remove();
          }
          btnEliminar.disabled = orderTable.rows.length === 0;
          colorRows();
        } else {
          alert('Error al eliminar el producto');
        }
      })
      .catch(() => alert('Error al eliminar el producto'));
    } else {
      alert('Seleccione un producto para eliminar');
    }
  });

  // Order table row selection for dynamically added rows
  orderTable.addEventListener('click', (e) => {
    let target = e.target;
    while (target && target.nodeName !== 'TR') {
      target = target.parentNode;
    }
    if (target && target.parentNode === orderTable) {
      // Remove 'selected' class from all rows
      const rows = orderTable.querySelectorAll('tr');
      rows.forEach(row => row.classList.remove('selected'));
      // Add 'selected' class to clicked row
      target.classList.add('selected');
      btnEliminar.disabled = false;
    } else {
      btnEliminar.disabled = true;
    }
  });

  // Color rows function
  function colorRows() {
    const rows = orderTable.querySelectorAll('tr');
    rows.forEach((row, index) => {
      if (index % 2 === 0) {
        row.style.backgroundColor = '#ffffff'; // even row color
        row.style.color = '#000000';
      } else {
        row.style.backgroundColor = '#d0e7d0'; // odd row color (light green)
        row.style.color = '#000000';
      }
    });
  }

  // Load order items on page load
  function loadOrderItems() {
    console.log('Loading order items for orderId:', <?php echo json_encode($_SESSION['order_id']); ?>);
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
      // Clear existing rows
      while (orderTable.firstChild) {
        orderTable.removeChild(orderTable.firstChild);
      }
      if (!data || data.length === 0) {
        btnEliminar.disabled = true;
        return;
      }
      // Use a Set to track unique item IDs to avoid duplicates
      const uniqueItemIds = new Set();
      data.forEach(item => {
        if (!uniqueItemIds.has(item.id_prod_x_orden)) {
          uniqueItemIds.add(item.id_prod_x_orden);
          const row = orderTable.insertRow();
          row.dataset.itemId = item.id_prod_x_orden;

          // Add radio button cell
          const selectCell = row.insertCell(0);
          const radio = document.createElement('input');
          radio.type = 'radio';
          radio.name = 'selectedItem';
          radio.value = item.id_prod_x_orden;
          selectCell.appendChild(radio);

          row.insertCell(1).textContent = item.int_cantidad;
          row.insertCell(2).textContent = item.producto;
          row.insertCell(3).textContent = item.int_producto_id;
          row.insertCell(4).textContent = item.id_prod_x_orden;
        }
      });
      btnEliminar.disabled = true; // Disable delete button initially
      colorRows();

      // Add event listener for radio buttons to enable delete button
      const radios = document.querySelectorAll('input[name="selectedItem"]');
      radios.forEach(radio => {
        radio.addEventListener('change', () => {
          btnEliminar.disabled = !radio.checked;
        });
      });
    })
    .catch(() => {
      alert('Error loading order items.');
    });
  }

  // Initial load
  loadOrderItems();

  // Order table row selection for dynamically added rows
  orderTable.addEventListener('click', (e) => {
    let target = e.target;
    while (target && target.nodeName !== 'TR') {
      target = target.parentNode;
    }
    if (target && target.parentNode === orderTable) {
      // Remove 'selected' class from all rows
      const rows = orderTable.querySelectorAll('tr');
      rows.forEach(row => row.classList.remove('selected'));
      // Add 'selected' class to clicked row
      target.classList.add('selected');
      btnEliminar.disabled = false;
    } else {
      btnEliminar.disabled = true;
    }
  });
});
</script>

</body>
</html>
