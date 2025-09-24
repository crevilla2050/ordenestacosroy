<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once 'db.php';

global $pdo;

// Function to get category-product tree
function getCategoryProductTree($pdo) {
    $stmt = $pdo->prepare("SELECT id_categoria, chr_nombre_cat FROM tbl_categorias WHERE bit_activo = 1 ORDER BY fl_orden");
    $stmt->execute();
    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $tree = [];
    foreach ($categories as $cat) {
        $stmtProd = $pdo->prepare("SELECT id_producto, chr_nombre_prod FROM tbl_productos WHERE id_categoria = ? AND int_activo = 1 ORDER BY chr_nombre_prod");
        $stmtProd->execute([$cat['id_categoria']]);
        $products = $stmtProd->fetchAll(PDO::FETCH_ASSOC);

        $children = [];
        foreach ($products as $prod) {
            $children[] = [
                'text' => $prod['chr_nombre_prod'],
                'id' => $prod['id_producto'],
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

// Function to get all variants
function getAllVariants($pdo) {
    $stmt = $pdo->prepare("SELECT id_variante_pl, chr_variante_nombre FROM tbl_variantes_platillos WHERE bit_activo = 1 ORDER BY chr_variante_nombre");
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Asignar Variantes a Producto</title>

<!-- Bootstrap CSS -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />

<!-- Bootstrap Icons -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet" />

<!-- Bootstrap Treeview CSS -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap-treeview@1.2.0/dist/bootstrap-treeview.min.css" rel="stylesheet" />

<!-- jQuery -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<!-- Bootstrap JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<!-- Bootstrap Treeview JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap-treeview@1.2.0/dist/bootstrap-treeview.min.js"></script>

<style>
  body, html {
    height: 100%;
  }
  .container-fluid {
    height: 100vh;
    display: flex;
    flex-direction: row;
    gap: 15px;
    padding-top: 15px;
  }
  .treeview-container {
    flex: 1 1 40%;
    border: 1px solid #ccc;
    border-radius: 6px;
    padding: 10px;
    overflow-y: auto;
    background-color: var(--timberwolf, #f5f5f5);
  }
  .variants-container {
    flex: 1 1 60%;
    border: 1px solid #ccc;
    border-radius: 6px;
    padding: 10px;
    overflow-y: auto;
    background-color: var(--timberwolf, #f5f5f5);
  }
  .variant-item {
    margin-bottom: 8px;
  }
  .btn-group-bottom {
    position: fixed;
    bottom: 15px;
    right: 15px;
    display: flex;
    gap: 10px;
  }
  #feedbackMessage {
    position: fixed;
    bottom: 70px;
    right: 15px;
    padding: 8px 12px;
    border-radius: 6px;
    display: none;
  }
</style>

</head>
<body>

<div class="container-fluid">
  <div class="treeview-container">
    <h4>Productos</h4>
    <div id="productTree"></div>
  </div>
  <div class="variants-container">
    <h4>Variantes</h4>
    <form id="variantsForm">
      <div id="variantsList" class="d-flex flex-wrap gap-3"></div>
    </form>
  </div>
</div>

<div class="btn-group-bottom">
  <button id="btnSave" class="btn btn-primary">Guardar Variantes</button>
  <button id="btnBack" class="btn btn-secondary">Regresar</button>
</div>

<div id="feedbackMessage" class="alert alert-success" role="alert"></div>

<script>
$(document).ready(function() {
  const productTree = $('#productTree');
  const variantsList = $('#variantsList');
  let selectedProductId = null;
  let allVariants = [];

  // Load product tree
  function loadProductTree() {
    productTree.treeview({
      data: <?php echo getCategoryProductTree($pdo); ?>,
      levels: 1,
      onNodeSelected: function(event, node) {
        if (node.selectable) {
          selectedProductId = node.id;
          loadAssignedVariants(selectedProductId);
        }
      }
    });
  }

  // Load all variants from PHP variable
  function loadAllVariants() {
    allVariants = <?php echo json_encode(getAllVariants($pdo)); ?>;
    renderVariants([]);
  }

  // Render variants checkboxes, checkedIds is array of variant IDs assigned to product
  function renderVariants(checkedIds) {
    console.log('Rendering variants. Checked IDs:', checkedIds);
    variantsList.empty();
    allVariants.forEach(variant => {
      const checkbox = $('<input>')
        .attr('type', 'checkbox')
        .attr('id', 'variant_' + variant.id_variante_pl)
        .attr('value', variant.id_variante_pl)
        .attr('name', 'variants')
        .prop('checked', false);
      const label = $('<label>')
        .attr('for', 'variant_' + variant.id_variante_pl)
        .text(variant.chr_variante_nombre);
      const container = $('<div>').addClass('variant-item').append(checkbox).append(label);
      variantsList.append(container);
    });
    // After rendering all checkboxes, check those in checkedIds
    checkedIds.forEach(id => {
      const selector = '#variant_' + id;
      console.log('Checking checkbox:', selector);
      $(selector).prop('checked', true);
    });
  }

  // Load assigned variants for selected product via AJAX
  function loadAssignedVariants(productId) {
    $.ajax({
      url: 'actions.php',
      method: 'POST',
      data: { action: 'getProductVariantsFromView', productId: productId },
      dataType: 'json',
      success: function(data) {
        if (Array.isArray(data)) {
          const assignedIds = data.map(v => parseInt(v.id_variante_pl));
          renderVariants(assignedIds);
        } else {
          renderVariants([]);
        }
      },
      error: function() {
        alert('Error al cargar las variantes asignadas.');
      }
    });
  }

  // Save assigned variants for selected product via AJAX
  $('#btnSave').on('click', function(e) {
    e.preventDefault();
    if (!selectedProductId) {
      alert('Seleccione un producto primero.');
      return;
    }
    const selectedVariants = [];
    $('input[name="variants"]:checked').each(function() {
      selectedVariants.push(parseInt($(this).val()));
    });
    $.ajax({
      url: 'actions.php',
      method: 'POST',
      contentType: 'application/json',
      data: JSON.stringify({
        action: 'saveProductVariants',
        productId: selectedProductId,
        variants: selectedVariants
      }),
      success: function(response) {
        if (response.success) {
          showFeedback('Variantes guardadas correctamente.');
        } else {
          showFeedback('Error al guardar variantes: ' + (response.error || 'Error desconocido'), true);
        }
      },
      error: function() {
        showFeedback('Error al guardar variantes.', true);
      }
    });
  });

  // Back button
  $('#btnBack').on('click', function() {
    window.location.href = 'main.php';
  });

  // Show feedback message
  function showFeedback(message, isError = false) {
    const feedback = $('#feedbackMessage');
    feedback.text(message);
    feedback.removeClass('alert-success alert-danger');
    feedback.addClass(isError ? 'alert-danger' : 'alert-success');
    feedback.fadeIn();
    setTimeout(() => feedback.fadeOut(), 3000);
  }

  // Initial load
  loadProductTree();
  loadAllVariants();
});
</script>

</body>
</html>
