<?php
require 'db_config.php';

// Verificación de seguridad de la sesión
if (!isset($_SESSION['company_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'No autorizado.']);
    exit;
}
$company_id = $_SESSION['company_id'];

// --- 1. ENCONTRAR EL PRODUCTO MÁS VENDIDO ---
$sql_best_product = "SELECT id, name, units_sold FROM products WHERE company_id = ? ORDER BY units_sold DESC LIMIT 1";
$stmt_best = $conn->prepare($sql_best_product);
$stmt_best->bind_param("i", $company_id);
$stmt_best->execute();
$result_best = $stmt_best->get_result();
$best_product = $result_best->fetch_assoc();
$stmt_best->close();

if (!$best_product) {
    echo json_encode(['answer' => 'Aún no hay datos de ventas suficientes para realizar un análisis.']);
    exit;
}

$product_id = $best_product['id'];
$product_name = $best_product['name'];
$units_sold = $best_product['units_sold'];

// --- 2. OBTENER LOS MENSAJES DE LOS CLIENTES QUE COMPRARON ESE PRODUCTO ---
$sql_messages = "SELECT m.message_text
                 FROM messages m
                 JOIN conversations c ON m.conversation_id = c.id
                 JOIN orders o ON o.conversation_id = c.id
                 JOIN order_items oi ON oi.order_id = o.id
                 WHERE oi.product_id = ? AND c.company_id = ? AND m.is_from_user = 1";

$stmt_messages = $conn->prepare($sql_messages);
$stmt_messages->bind_param("ii", $product_id, $company_id);
$stmt_messages->execute();
$result_messages = $stmt_messages->get_result();

$all_messages_text = "";
while($row = $result_messages->fetch_assoc()) {
    $all_messages_text .= strtolower($row['message_text']) . " ";
}
$stmt_messages->close();

// --- 3. ANÁLISIS BÁSICO DE PALABRAS CLAVE ---
$keywords = ['color', 'colores', 'precio', 'cuesta', 'valor', 'talla', 'tamaño', 'medida', 'envío', 'entrega', 'disponible', 'disponibilidad', 'existencia'];
$word_counts = array_fill_keys($keywords, 0);
$words = preg_split('/[\s,.]+/', $all_messages_text); // Divide el texto en palabras

foreach ($words as $word) {
    if (in_array($word, $keywords)) {
        // Agrupamos sinónimos
        if ($word === 'colores') $word = 'color';
        if ($word === 'cuesta' || $word === 'valor') $word = 'precio';
        if ($word === 'tamaño' || $word === 'medida') $word = 'talla';
        if ($word === 'entrega') $word = 'envío';
        if ($word === 'disponibilidad' || $word === 'existencia') $word = 'disponible';
        
        $word_counts[$word]++;
    }
}

// Ordenamos las palabras clave por frecuencia para encontrar las más importantes
arsort($word_counts);
$top_keywords = array_slice(array_filter($word_counts), 0, 3); // Top 3, ignorando las que tienen 0

// --- 4. CONSTRUIR LA RESPUESTA ---
$answer_html = "¡Claro! Aquí tienes el análisis de tu producto estrella:\n\n";
$answer_html .= "
* **Producto Más Vendido:** **{$product_name}** con **{$units_sold}** unidades vendidas.
";

if (!empty($top_keywords)) {
    $answer_html .= "* **Análisis de Compradores:** Al analizar las conversaciones de los clientes que compraron este producto, los temas de mayor interés antes de comprar son:\n";
    $i = 1;
    foreach ($top_keywords as $keyword => $count) {
        $answer_html .= "    * **{$i}.** El **{$keyword}** del producto.
";
        $i++;
    }
    $answer_html .= "\nEsto sugiere que destacar estas características en tus publicaciones podría mejorar tus ventas.";
} else {
    $answer_html .= "* **Análisis de Compradores:** No se encontraron suficientes palabras clave en las conversaciones para generar un análisis detallado del comportamiento de los compradores.";
}


echo json_encode(['answer' => $answer_html]);

$conn->close();
?>