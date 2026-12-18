<?php
$total = (int)$conn->execute_query("SELECT COUNT(*) FROM gas_slips gs WHERE $totalScope", $totalArgs)->fetch_row()[0];
