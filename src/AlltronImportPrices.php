<?php

namespace Supsign\Alltron;

use App\ProductSupplier;
use App\Vat;
use Exception;
use Illuminate\Support\Facades\Storage;

class AlltronImportPrices extends AlltronImport
{
	protected 
		$logFile = 'AlltronPriceLog.txt',
		$dataKey = 'item',
		$sourceFile = 'PreisdatenV2.XML';

	public function import()
	{
		Storage::delete($this->logPath.$this->logFile);

		try {
			$this->importPrices();
		} catch (Exception $e) {
			$this->writeLog('Caught exception: '.$e->getMessage());

			return $this;
		}

		return $this;
	}

	public function importPrices() 
	{
		$this
			->writeLog('Start Downloading: '.$this->sourceFile)
			->downloadFile()
			->writeLog($this->sourceFile.' download complete');

		$i = 0;

		foreach ($this->getData() AS $entry) {
			try {
				$productSupplier = ProductSupplier::where([
					'supplier_product_id' => $entry->LITM,
					'supplier_id' => 1
				])->first();

				$product = $productSupplier?->product;

				// Der Export legt neue Artikel erst mit Einkaufspreis an, sie brauchen ihn deshalb schon vor der myfactory-ID.
				if (!$product OR (!$product->mf_product_id AND ($product->category?->ignore ?? true))) {
					continue;
				}

				$this->writeLog('Starting to write Price for: '.$productSupplier->product->name.' - '.$productSupplier->supplier_product_id);

				$productSupplier->product->recommended_retail_price = (float)$entry->price->ECPR;
				$productSupplier->product->save();

				$vat = Vat::where('rate', $entry->price->VATR)->first();

				if (!$vat) {
					throw new Exception('Tax Rate "'.$entry->price->VATR.'" not found', 1);
				}

				$i++;

				if ($productSupplier->prices->last() && $productSupplier->prices->last()->amount == $entry->price->EXPR) {
					continue;
				}

				$productSupplier->prices()->create([
					'amount' => $entry->price->EXPR,
					'vat_id' => $vat->id,
				]);
			} catch (Exception $e) {
				$this->writeLog('Caught exception: '.$e->getMessage());
			}
		}

		$this->writeLog($i.' prices imported or update');

		return $this;
	}
}
