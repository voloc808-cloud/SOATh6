<?php
$router->get('/health', ['uses' => 'ReportController@health']);
$router->group(['prefix' => 'reports', 'middleware' => 'auth'], function () use ($router) {
    $router->get('products', ['uses' => 'ReportController@products']);
    $router->get('products/{id:[0-9]+}', ['uses' => 'ReportController@product']);
    $router->post('products', ['uses' => 'ReportController@createProducts']);
    $router->delete('products/{id:[0-9]+}', ['uses' => 'ReportController@deleteProduct']);
    $router->get('orders', ['uses' => 'ReportController@orders']);
    $router->get('orders/{id:[0-9]+}', ['uses' => 'ReportController@order']);
    $router->post('orders', ['uses' => 'ReportController@create']);
    $router->delete('orders/{id:[0-9]+}', ['uses' => 'ReportController@deleteOrder']);
});
