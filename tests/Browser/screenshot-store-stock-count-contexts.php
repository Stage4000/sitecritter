<?php

declare(strict_types=1);

/**
 * Explicit synthetic display DTOs for the real views. No stock mutation or
 * receipt lookup is dispatched here; transaction/authority proof is separate.
 */
function screenshot_store_stock_count_contexts(array $base): array
{
    $path = '/services/10/store/products/1';
    $row = ['id'=>1, 'revision'=>'1', 'name'=>'Synthetic blue option', 'sku'=>'SYNTHETIC-BLUE',
        'stock_quantity'=>7, 'available'=>1];
    $intent = ['website_id'=>'20', 'product_revision'=>'1', 'operation_key'=>str_repeat('a',64),
        'note'=>'Synthetic shelf count. Display fixture only.',
        'rows'=>[['id'=>1, 'revision'=>'1', 'recorded'=>'7', 'count'=>'0']]];
    $countRow = ['id'=>1, 'revision'=>'1', 'name'=>$row['name'], 'sku'=>$row['sku'],
        'before'=>'7', 'count'=>'0', 'delta'=>'-7', 'newRevision'=>'2'];
    $receipt = ['schema'=>1, 'websiteId'=>20, 'customerId'=>1, 'serviceId'=>10, 'productId'=>1,
        'productName'=>'Synthetic display product', 'actorId'=>1, 'note'=>$intent['note'],
        'rows'=>[$countRow], 'recordedAt'=>'2030-04-05 12:00:00'];
    $common = array_replace($base, ['service'=>array_replace($base['service'], ['id'=>10]),
        'website'=>['id'=>20, 'name'=>'Synthetic Store', 'builder_enrolled_at'=>'2030-01-01 00:00:00'],
        'product'=>['id'=>1, 'name'=>'Synthetic display product', 'revision'=>1],
        'variants'=>[$row], 'countMode'=>'entry', 'countBase'=>$path.'/stock-count',
        'productPath'=>$path, 'variantsPath'=>$path.'/variants', 'countSearch'=>'', 'countStock'=>'',
        'entry'=>['operation_key'=>$intent['operation_key']], 'notice'=>'', 'workspaceSection'=>'products', 'canEdit'=>true,
        'savedCounts'=>[['id'=>1, 'recordedAt'=>$receipt['recordedAt'], 'options'=>1, 'changes'=>1, 'note'=>$intent['note']]],
        'savedCountsBefore'=>null, 'savedCountsNextBefore'=>null]);
    $state = static fn(array $data, string $view='customer/store-stock-count'): array => ['view'=>$view, 'data'=>$data];
    return [
        'entry'=>$state($common),
        'review'=>$state(array_replace($common, ['countMode'=>'review', 'intent'=>$intent,
            'countRows'=>[$countRow], 'fingerprint'=>str_repeat('b',64)])),
        'receipt'=>$state(array_replace($common, ['countMode'=>'receipt', 'receipt'=>$receipt, 'receiptId'=>1])),
        'paused'=>$state(array_replace($common, ['countMode'=>'paused',
            'notice'=>'Synthetic uncertain outcome: check the saved receipt before retrying this exact request.',
            'entry'=>array_replace($intent, ['rows'=>[1=>$intent['rows'][0]], 'fingerprint'=>str_repeat('b',64)])])),
        'unavailable'=>$state(['status'=>503, 'backUrl'=>$path.'/variants'], 'customer/store-stock-count-unavailable'),
    ];
}
