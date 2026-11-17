
                    // Sync with Warehouse Inventory Stock & Transaction Ledger
                    if ($gatePass->stock_out_id) {
                        $stockOutItem = \Modules\Inventory\Entities\InventoryStockOutItem::where('stock_out_id', $gatePass->stock_out_id)
                            ->where('product_id', $item->product_id)
                            ->first();

                        if ($stockOutItem) {
                            $stockOutItem->returned_quantity = (float)$stockOutItem->returned_quantity + $returnQty;
                            if ($stockOutItem->returned_quantity >= $stockOutItem->quantity) {
                                $stockOutItem->status = 'returned';
                            } else {
                                $stockOutItem->status = 'partial_returned';
                            }
                            $stockOutItem->save();

                            // Restore serials back to available in warehouse if serial tracked
                            if ($stockOutItem->serials()->count() > 0) {
                                $stockOutItem->serials()->where('status', 'issued')
                                    ->limit((int)$returnQty)
                                    ->update([
                                        'status' => 'available',
                                        'warehouse_id' => $stockOutItem->warehouse_id,
                                        'stock_out_item_id' => null
                                    ]);
                            }

                            // Add stock back to warehouse current stock and write to inventory_transactions ledger
                            \Modules\Inventory\Services\StockManagerService::addStock(
                                $gatePass->company_id ?? (company() ? company()->id : 1),
                                $item->product_id,
                                $stockOutItem->warehouse_id,
                                $returnQty,
                                'return',
                                $returnNumber,
                                null,
                                "Returned via Gate Pass #{$gatePass->request_number} (Ref: {$returnNumber})",
                                user()->id,
                                [],
                                'gate_pass_return',
                                $returnEntry->id
                            );
                        }
                    }