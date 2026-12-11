<?php

function gasSlipTransactionType($value): string
{
    if (!in_array($value, ['normal', 'advance'], true)) {
        throw new InvalidArgumentException('Invalid gas slip transaction type.');
    }
    return $value;
}

function gasSlipCatalogId($value): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false || (!is_string($value) && !is_int($value))) {
        throw new InvalidArgumentException('Select a valid vehicle, route or fuel item.');
    }
    return $id;
}

function gasSlipNormalQuantity(array $vehicle, array $routes): ?string
{
    $distance = 0.0;
    $longest = null;
    foreach ($routes as $route) {
        $km = (float) $route['distance_km'];
        if ($km > $distance) {
            $distance = $km;
            $longest = $route;
        }
    }

    $allocation = (float) ($longest['fuel_allocation'] ?? 0);
    if ((int) ($longest['is_fixed_fuel'] ?? 0) === 1) {
        return number_format($allocation, 2, '.', '');
    }

    $efficiency = (float) $vehicle['km_per_liter'];
    switch ($vehicle['category']) {
        case '2-wheels':
            return $allocation > 0 ? number_format($allocation + (count($routes) - 1) * 0.6, 2, '.', '') : null;
        case '4-wheels':
            $idling = 0;
            break;
        case 'trucks':
            $idling = (float) $vehicle['idling_rate'] * 6;
            break;
        default:
            return null;
    }
    return $distance > 0 && $efficiency > 0
        ? number_format(ceil($idling + $distance / $efficiency), 2, '.', '')
        : null;
}

function gasSlipPositiveQuantity($value, bool $advance): string
{
    if (is_string($value) && str_starts_with($value, '.')) {
        $value = '0' . $value;
    }
    $pattern = $advance ? '/^[0-9]+(?:\.[0-9]{1,2})?$/D' : '/^[0-9]+(?:\.[0-9]+)?$/D';
    if ((!is_string($value) && !is_int($value)) || strlen((string) $value) > 10 ||
        !preg_match($pattern, (string) $value) || (float) $value <= 0) {
        throw new InvalidArgumentException($advance
            ? 'Enter positive actual quantities with up to two decimal places and 10 characters.'
            : 'Enter valid positive fuel quantities that fit the quantity field.');
    }
    return (string) $value;
}

function validateGasSlipFuel(mysqli $conn, string $type, int $vehicleId, int $areaId, array $routeIds, array $entries, array $historicalFuel = []): array
{
    if (!$routeIds || !$entries || count(array_unique($routeIds)) !== count($routeIds)) {
        throw new InvalidArgumentException('Select distinct destinations and at least one fuel item.');
    }

    $stmt = $conn->prepare("SELECT category, km_per_liter, idling_rate FROM vehicles WHERE id = ? AND status = 'active'");
    $stmt->bind_param('i', $vehicleId);
    $stmt->execute();
    $vehicle = $stmt->get_result()->fetch_assoc();
    if (!$vehicle) {
        throw new InvalidArgumentException('Select an active vehicle.');
    }
    $stmt->close();

    $stmt = $conn->prepare("SELECT r.distance_km, r.fuel_allocation, r.is_fixed_fuel FROM routes r
        JOIN areas a ON a.area_name = r.area WHERE r.id = ? AND a.id = ? AND r.status = 'active'");
    $routes = [];
    foreach ($routeIds as $id) {
        $stmt->bind_param('ii', $id, $areaId);
        $stmt->execute();
        $route = $stmt->get_result()->fetch_assoc();
        if (!$route) {
            throw new InvalidArgumentException('A route is unavailable for your area. Reload and select destinations again.');
        }
        $routes[] = $route;
    }
    $stmt->close();

    $expected = $type === 'normal' ? gasSlipNormalQuantity($vehicle, $routes) : null;
    $stmt = $conn->prepare("SELECT name FROM fuel_items WHERE id = ? AND status = 'active'");
    $validated = [];
    $seen = [];
    foreach ($entries as $entry) {
        if (!is_array($entry)) {
            throw new InvalidArgumentException('Invalid fuel request.');
        }
        $id = gasSlipCatalogId($entry['id'] ?? null);
        if (isset($seen[$id])) {
            throw new InvalidArgumentException('Select each fuel item only once.');
        }
        $seen[$id] = true;
        $container = array_key_exists('container', $entry) ? $entry['container'] : 'no';
        if (!is_string($container) || !in_array(strtolower($container), ['yes', 'no'], true)) {
            throw new InvalidArgumentException('Invalid fuel request container value.');
        }
        $container = strtolower($container);
        if (array_key_exists($id, $historicalFuel)) {
            if ($container !== 'yes' || ($entry['qty'] ?? null) !== $historicalFuel[$id]) {
                throw new InvalidArgumentException('Historical container entries must retain their saved fuel item and quantity.');
            }
            // The edit keeps this existing database row in place.
            unset($historicalFuel[$id]);
            continue;
        }
        if ($container !== 'no') {
            throw new InvalidArgumentException('New fuel requests must use container No.');
        }

        $stmt->bind_param('i', $id);
        $stmt->execute();
        $item = $stmt->get_result()->fetch_assoc();
        if (!$item || ($vehicle['category'] === '2-wheels' && strtolower($item['name']) === 'diesel')) {
            throw new InvalidArgumentException('Replace or remove the fuel item that is unavailable for this vehicle.');
        }
        $quantity = gasSlipPositiveQuantity($entry['qty'] ?? null, $type === 'advance');
        if ($type === 'normal' &&
            in_array(strtolower($item['name']), ['diesel', 'unleaded'], true)) {
            if ($expected === null || (float) $quantity !== (float) $expected) {
                throw new InvalidArgumentException('The calculated fuel quantity no longer matches the catalog. Reload and review vehicle, destinations and fuel.');
            }
            // Retain the former normal-save representation without trailing zeroes.
            $quantity = rtrim(rtrim($expected, '0'), '.');
        }
        $validated[$id] = ['fuel_item_id' => $id, 'quantity' => $quantity, 'container' => 'no'];
    }
    $stmt->close();
    if ($historicalFuel) {
        throw new InvalidArgumentException('Historical container entries cannot be removed from the draft.');
    }
    return $validated;
}
