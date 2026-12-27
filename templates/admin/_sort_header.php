<?php
$aria = $sortAria($sortKey);
?>
<th scope="col" data-sort="<?= $e($sortKey) ?>"<?= $aria !== '' ? ' aria-sort="' . $e($aria) . '"' : '' ?>><a data-table-sort-button href="<?= $e($sortUrl($sortKey)) ?>"><?= $e($sortLabel) ?></a></th>
