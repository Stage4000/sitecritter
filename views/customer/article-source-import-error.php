<?php

echo \App\View\ArticleSourceImportView::rejectionBody((int) $serviceId, $destination ?? '', $notice);
