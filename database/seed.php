<?php
// Generate SQL for an empty LocalMarket database; never connect or reset data.
declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc !== 4 || !preg_match('/^[0-9]{1,9}$/D', $argv[1]) ||
    !in_array($argv[2], ['small', 'medium', 'large'], true)) {
    fwrite(STDERR, "Usage: php seed.php SEED small|medium|large YYYY-MM-DDTHH:MM:SSZ\n");
    exit(1);
}
$reference = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $argv[3], new DateTimeZone('UTC'));
if (!$reference || $reference->format('Y-m-d\TH:i:s\Z') !== $argv[3]) {
    fwrite(STDERR, "Reference time must be a valid UTC timestamp.\n");
    exit(1);
}
$seed = $argv[1];
[$users, $listings, $favorites, $views] = match ($argv[2]) {
    'small' => [100, 500, 1000, 5000],
    'medium' => [5000, 20000, 20000, 200000],
    'large' => [50000, 200000, 500000, 5000000],
};
function value(int $i, string $kind, int $max): int {
    global $seed;
    return hexdec(substr(hash('sha256', "$seed:$kind:$i"), 0, 7)) % $max;
}
function sql(string $s): string { return "'" . str_replace("'", "''", $s) . "'"; }
function stamp(int $days): string {
    global $reference;
    return sql($reference->modify("-$days days")->format('Y-m-d H:i:sP'));
}
function listingOwner(int $listingId, int $userCount): int {
    return $listingId <= 4 ? ($listingId % 2 === 0 ? 2 : 1) : 1 + value($listingId, 'owner', $userCount);
}
function listingAge(int $listingId): int {
    return $listingId <= 4 ? 10 : 1 + value($listingId, 'listing-date', 180);
}
function batch(string $table, string $columns, array &$rows): void {
    if ($rows) {
        echo "INSERT INTO public.$table ($columns) VALUES\n", implode(",\n", $rows), ";\n";
        $rows = [];
    }
}
function addRow(string $table, string $columns, array &$rows, string $row): void {
    $rows[] = "($row)";
    if (count($rows) === 500) batch($table, $columns, $rows);
}

echo "BEGIN;\nSET LOCAL TIME ZONE 'UTC';\n";
echo "LOCK TABLE public.cities, public.categories, public.users, public.listings, public.images, public.favorites, public.view_history IN ACCESS EXCLUSIVE MODE;\n";
echo "DO \$\$ BEGIN IF EXISTS (SELECT 1 FROM public.cities UNION ALL SELECT 1 FROM public.categories UNION ALL SELECT 1 FROM public.users UNION ALL SELECT 1 FROM public.listings UNION ALL SELECT 1 FROM public.images UNION ALL SELECT 1 FROM public.favorites UNION ALL SELECT 1 FROM public.view_history) THEN RAISE EXCEPTION 'LocalMarket tables must be empty'; END IF; END \$\$;\n";
echo "INSERT INTO public.cities (id,name,latitude,longitude) VALUES (1,'Helsinki',60.169900,24.938400),(2,'Tampere',61.497800,23.761000),(3,'Turku',60.451800,22.266600),(4,'Oulu',65.012100,25.465100);\n";
echo "INSERT INTO public.categories (id,name) VALUES (1,'Huonekalut'),(2,'Elektroniikka'),(3,'Vaatteet'),(4,'Urheilu');\n";
$rows = [];
for ($i = 1; $i <= $users; $i++) {
    $email = sql("user$i@example.invalid");
    $name = sql("Kayttaja $i");
    addRow('users', 'id,email,password_hash,display_name,city_id,created_at', $rows, "$i,$email,'!', $name," . (1 + value($i, 'user-city', 4)) . ',' . stamp(365));
}
batch('users', 'id,email,password_hash,display_name,city_id,created_at', $rows);
$conditions = ['poor', 'fair', 'good', 'excellent'];
$sampleTitles = ['Tennarit', 'Televisio', 'Tuoli', 'Talvikengät', 'Talvitakki', 'Kahvinkeitin', 'Pöytävalaisin', 'Kirjahylly', 'Reppu', 'Polkupyörä'];
$sampleCategories = [3, 2, 1, 3, 3, 2, 1, 1, 3, 4];
for ($i = 1; $i <= $listings; $i++) {
    $owner = listingOwner($i, $users);
    $category = 1 + value($i, 'category', 4);
    $city = 1 + value($i, 'city', 4);
    $title = sql("Tavara $i");
    $description = sql("Esimerkkituote $i");
    $price = 100 + value($i, 'price', 50000);
    $condition = sql($conditions[value($i, 'condition', 4)]);
    $status = sql($i === 2 ? 'sold' : ($i === 3 ? 'withdrawn' : 'active'));
    $date = stamp(listingAge($i));
    if ($i <= count($sampleTitles)) {
        $title = sql($sampleTitles[$i - 1]);
        $category = $sampleCategories[$i - 1];
    }
    // The first four listings are a stable, small functional fixture.
    if ($i <= 4) {
        $owner = $i % 2 === 0 ? 2 : 1;
        $city = $i === 2 ? 2 : 1;
        $price = 1000;
        $condition = sql('good');
        $date = stamp(10);
    }
    addRow('listings', 'id,user_id,category_id,city_id,title,description,price_cents,condition,status,created_at,updated_at', $rows, "$i,$owner,$category,$city,$title,$description,$price,$condition,$status,$date,$date");
}
batch('listings', 'id,user_id,category_id,city_id,title,description,price_cents,condition,status,created_at,updated_at', $rows);
$sampleImages = ['sneakers.png', 'television.png', 'chair.png', 'boots.png', 'jacket.png',
    'coffee-maker.png', 'lamp.png', 'bookshelf.png', 'backpack.png', 'bicycle.png'];
foreach ($sampleImages as $index => $image) {
    $listingId = $index + 1;
    $key = sql('assets/sample-images/' . $image);
    addRow('images', 'listing_id,relative_key,position,created_at', $rows, "$listingId,$key,0," . stamp(listingAge($listingId)));
}
batch('images', 'listing_id,relative_key,position,created_at', $rows);
for ($i = 0, $added = 0; $added < $favorites; $i++) {
    // Enumerating the cartesian product makes each pair unique and concentrates activity on popular listings.
    $user = 1 + ($i % $users);
    $listing = 1 + intdiv($i, $users);
    if ($user === listingOwner($listing, $users)) continue;
    $age = value($i, 'favorite-date', min(listingAge($listing), 30));
    addRow('favorites', 'user_id,listing_id,created_at', $rows, "$user,$listing," . stamp($age));
    $added++;
}
batch('favorites', 'user_id,listing_id,created_at', $rows);
for ($i = 1; $i <= $views; $i++) {
    $userPool = $i % 5 < 4 ? max(1, intdiv($users, 20)) : $users;
    $user = 1 + value($i, 'view-user', $userPool);
    $pool = $i % 5 < 4 ? max(1, intdiv($listings, 20)) : $listings;
    $listing = 1 + value($i, 'view-listing', $pool);
    $age = value($i, 'view-date', min(listingAge($listing), 30));
    addRow('view_history', 'id,user_id,listing_id,viewed_at', $rows, "$i,$user,$listing," . stamp($age));
}
batch('view_history', 'id,user_id,listing_id,viewed_at', $rows);
foreach (['cities', 'categories', 'users', 'listings', 'view_history'] as $table) {
    echo "SELECT setval(pg_get_serial_sequence('public.$table','id'), (SELECT max(id) FROM public.$table));\n";
}
echo "COMMIT;\n";
