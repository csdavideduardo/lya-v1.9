<?php
require 'db_config.php'; // Incluye la configuración de la base de datos y inicia la sesión.

// Siempre devolveremos JSON, incluso en caso de error.
header('Content-Type: application/json');

// Un manejador de errores personalizado para capturar incluso errores fatales.
set_error_handler(function($severity, $message, $file, $line) {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

try {
    if (!isset($_SESSION['company_id'])) {
        http_response_code(401);
        echo json_encode(['error' => 'No autorizado. Sesión no encontrada.']);
        exit;
    }

    $company_id = $_SESSION['company_id'];
    $sender_id = $_GET['sender_id'] ?? null;

    if (!$sender_id) {
        http_response_code(400);
        echo json_encode(['error' => 'Falta el sender_id.']);
        exit;
    }

    // Paso 1: Obtener el ID de la conversación de forma segura.
    $stmt_conv = $conn->prepare("SELECT id FROM conversations WHERE sender_id = ? AND company_id = ?");
    $stmt_conv->bind_param("si", $sender_id, $company_id);
    $stmt_conv->execute();
    $conversation = $stmt_conv->get_result()->fetch_assoc();
    $stmt_conv->close();
    
    $products = [];
    if ($conversation) {
        $conversation_id = $conversation['id'];

        // Paso 2: Ejecutar la consulta para obtener los productos del carrito.
        // ATENCIÓN: Si el error persiste, es casi seguro que uno de estos nombres de columna está mal en tu base de datos.
        // Ej: p.image_url, p.name, p.price, ci.quantity
        $sql = "SELECT 
                    p.id, 
                    p.name, 
                    p.price, 
                    p.image_url, 
                    ci.quantity 
                FROM cart_items ci
                JOIN products p ON ci.product_id = p.id
                WHERE ci.conversation_id = ?";
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            // Este error significa que la consulta SQL tiene un error de sintaxis o un nombre de tabla/columna incorrecto.
             throw new Exception('Error SQL al PREPARAR la consulta: ' . $conn->error);
        }

        $stmt->bind_param("i", $conversation_id);
        
        if (!$stmt->execute()) {
            // Este error suele ocurrir si hay un problema con los datos o tipos.
            throw new Exception('Error SQL al EJECUTAR la consulta: ' . $stmt->error);
        }

        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $products[] = $row;
        }
        $stmt->close();
    }
    
    // Devolver siempre un array JSON válido, incluso si está vacío.
    echo json_encode($products);

} catch (Exception $e) {
    // Si algo falla en cualquier punto, capturamos el error y devolvemos un JSON descriptivo.
    http_response_code(500);
    echo json_encode([
        'error' => 'Un error crítico ocurrió en el servidor.',
        'message' => $e->getMessage(),
        'line' => $e->getLine(),
        'file' => basename($e->getFile())
    ]);
} finally {
    // Nos aseguramos de cerrar la conexión si todavía está abierta.
    if (isset($conn) && $conn->ping()) {
        $conn->close();
    }
}
?>