<?php
//asasasasasasasas
$countries = [
        ["id" => 23, "Country" => "Philippines", "Capital" => "Manila", "Currency" => "Peso", "Continent" => "Asia"],
        ["id" => 24, "Country" => "Japan", "Capital" => "Tokyo", "Currency" => "Yen", "Continent" => "Asia"],
        ["id" => 25, "Country" => "Denmark", "Capital" => "Copenhagen", "Currency" => "Danish Krone", "Continent" => "Europe"],
        ["id" => 26, "Country" => "Qatar", "Capital" => "Doha", "Currency" => "Riyal", "Continent" => "Asia"],
        ["id" => 27, "Country" => "Singapore", "Capital" => "Singapore", "Currency" => "Dollar", "Continent" => "Asia"]
    ];

    $sortType = isset($_GET['sorttype']) ? $_GET['sorttype'] : "id_asc";

    $highlightColumn = "";
    if (strpos($sortType, "id") !== false) $highlightColumn = "id";
    elseif (strpos($sortType, "country") !== false) $highlightColumn = "country";
    elseif (strpos($sortType, "capital") !== false) $highlightColumn = "capital";
    elseif (strpos($sortType, "currency") !== false) $highlightColumn = "currency";
    elseif (strpos($sortType, "continent") !== false) $highlightColumn = "continent";

    switch ($sortType) {
        case 'id_asc':
            usort($countries, fn($a, $b) => $a["id"] - $b["id"]);
            break;
        case 'id_desc':
            usort($countries, fn($a, $b) => $b["id"] - $a["id"]);
            break;
        case 'country_asc':
            usort($countries, fn($a, $b) => strcmp($a["Country"], $b["Country"]));
            break;
        case 'country_desc':
            usort($countries, fn($a, $b) => strcmp($b["Country"], $a["Country"]));
            break;
        case 'capital_asc':
            usort($countries, fn($a, $b) => strcmp($a["Capital"], $b["Capital"]));
            break;
        case 'capital_desc':
            usort($countries, fn($a, $b) => strcmp($b["Capital"], $a["Capital"]));
            break;
        case 'currency_asc':
            usort($countries, fn($a, $b) => strcmp($a["Currency"], $b["Currency"]));
            break;
        case 'currency_desc':
            usort($countries, fn($a, $b) => strcmp($b["Currency"], $a["Currency"]));
            break;
        case 'continent_asc':
            usort($countries, fn($a, $b) => strcmp($a["Continent"], $b["Continent"]));
            break;
        case 'continent_desc':
            usort($countries, fn($a, $b) => strcmp($b["Continent"], $a["Continent"]));
            break;
    }
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Array - USORT</title>
    <link rel="stylesheet" href="Styles.css">
    <style>
        select {
            font-size: 18px;
            padding: 5px;
            border: solid;
            border-color: gray;
            border-radius: 20px;
        }

        tr, th, td {
            font-size: 18px;
            padding: 5px;
            border: solid;
            border-color: gray;
            border-radius: 10px;
            border-width: 10;
        }

        table{
            border: hotpink;
            border-collapse: separate;
            border-width: 10;
            width: 75%;
            border-radius: 15px;
            border-style: double;
            background-color: floralwhite;
        }
        .highlight {
            background: #d8b8f2 !important; /* Yellow highlight */
        }
    </style>
</head>

<body style="background: #f279bd;">
    <center>
        <h1>˙⋆✮ ── Array - USORT ── ✮⋆˙</h1>

        <h2>USORT</h2>
        <select id="sortDropdown">
            <optgroup label="ID">
                <option value="id_asc" <?= ($sortType == "id_asc") ? "selected" : "" ?>>Sort By ID (Ascending / A-Z)</option>
                <option value="id_desc" <?= ($sortType == "id_desc") ? "selected" : "" ?>>Sort By ID (Descending / Z-A)</option>
            </optgroup>

            <optgroup label="Country">
                <option value="country_asc" <?= ($sortType == "country_asc") ? "selected" : "" ?>>Sort By Country (Ascending / A-Z)</option>
                <option value="country_desc" <?= ($sortType == "country_desc") ? "selected" : "" ?>>Sort By Country (Descending / Z-A)</option>
            </optgroup>

            <optgroup label="Capital">
                <option value="capital_asc" <?= ($sortType == "capital_asc") ? "selected" : "" ?>>Sort By Capital (Ascending / A-Z)</option>
                <option value="capital_desc" <?= ($sortType == "capital_desc") ? "selected" : "" ?>>Sort By Capital (Descending / Z-A)</option>
            </optgroup>

            <optgroup label="Currency">
                <option value="currency_asc" <?= ($sortType == "currency_asc") ? "selected" : "" ?>>Sort By Currency (Ascending / A-Z)</option>
                <option value="currency_desc" <?= ($sortType == "currency_desc") ? "selected" : "" ?>>Sort By Currency (Descending / Z-A)</option>
            </optgroup>

            <optgroup label="Continent">
                <option value="continent_asc" <?= ($sortType == "continent_asc") ? "selected" : "" ?>>Sort By Continent (Ascending / A-Z)</option>
                <option value="continent_desc" <?= ($sortType == "continent_desc") ? "selected" : "" ?>>Sort By Continent (Descending / Z-A)</option>
            </optgroup>
        </select>

        <br><br>

        <table>
            <thead>
                <tr>
                    <th class="<?= ($highlightColumn == "id") ? "highlight" : "" ?>">ID</th>
                    <th class="<?= ($highlightColumn == "country") ? "highlight" : "" ?>">COUNTRY</th>
                    <th class="<?= ($highlightColumn == "capital") ? "highlight" : "" ?>">CAPITAL</th>
                    <th class="<?= ($highlightColumn == "currency") ? "highlight" : "" ?>">CURRENCY</th>
                    <th class="<?= ($highlightColumn == "continent") ? "highlight" : "" ?>">CONTINENT</th>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($countries as $country): ?>
                    <tr>
                        <td><?= $country["id"] ?></td>
                        <td><?= htmlspecialchars($country["Country"]) ?></td>
                        <td><?= htmlspecialchars($country["Capital"]) ?></td>
                        <td><?= htmlspecialchars($country["Currency"]) ?></td>
                        <td><?= htmlspecialchars($country["Continent"]) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <script>
            document.getElementById("sortDropdown").addEventListener("change", function () {
                const selectedSort = this.value;
                window.location.href = `${window.location.pathname}?sorttype=${selectedSort}`;
            });
        </script>
    </center>
</body>

</html>
