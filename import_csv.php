<?php
require 'db_config.php';

$response = ['status' => 'error', 'message' => 'No se recibió ningún archivo.'];

if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] == UPLOAD_ERR_OK) {
    $file_path = $_FILES['csv_file']['tmp_name'];
    
    $imported = 0;
    $updated = 0;
    $failed = 0;

    // Abrimos el archivo CSV para leerlo
    if (($handle = fopen($file_path, "r")) !== FALSE) {
        // Obtenemos las cabeceras (la primera fila)
        $headers = fgetcsv($handle, 1000, ",");
        // Quitamos caracteres extraños de las cabeceras
        $headers = array_map(function($h) { return trim(preg_replace('/[\x00-\x1F\x80-\xFF]/', '', $h)); }, $headers);

        $conn->begin_transaction();

        while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
            $row = array_combine($headers, $data);

            // Preparamos el SQL para insertar o actualizar si el SKU ya existe
            $sql = "INSERT INTO products (sku, name, description, price, cost, category, stock, image_url) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE 
                        name=VALUES(name), description=VALUES(description), price=VALUES(price), 
                        cost=VALUES(cost), category=VALUES(category), stock=VALUES(stock), image_url=VALUES(image_url)";
            
            $stmt = $conn->prepare($sql);
            
            if ($stmt) {
                $stmt->bind_param("sssddsis", 
                    $row['sku'], $row['name'], $row['description'], $row['price'], 
                    $row['cost'], $row['category'], $row['stock'], $row['image_url']
                );

                if ($stmt->execute()) {
                    // Si el ID insertado es nuevo, fue una inserción. Si no, fue una actualización.
                    if ($stmt->insert_id > 0) {
                        $imported++;
                    } else {
                        $updated++;
                    }
                } else {
                    $failed++;
                }
                $stmt->close();
            } else {
                $failed++;
            }
        }
        fclose($handle);
        $conn->commit();
        $response = [
            'status' => 'success', 
            'message' => "Importación completada. Productos nuevos: $imported. Productos actualizados: $updated. Errores: $failed."
        ];
    } else {
        $response['message'] = 'No se pudo abrir el archivo CSV.';
    }
}

header('Content-Type: application/json');
echo json_encode($response);
$conn->close();
?>