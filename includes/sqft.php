<?php
if(!defined('ABSPATH'))exit;
/**
 * Square feet billing for Quotations and Orders.
 * Total Sq ft = Length x Height x Qty, Amount = Total Sq ft x Rate. Used only when the UOM is Sqft and both sizes are filled.
 * The billed sq ft is stored on the item row, so documents saved before v2.10.155 keep their amounts.
 */
trait BSOERP_Sqft {
 function is_sqft_uom($uom){return in_array(preg_replace('/[^a-z]/','',strtolower((string)$uom)),['sqft','sqfts','sft','sqfeet','sqfoot','squarefeet','squarefoot','squareft'],true);}
 /** Total Sq ft for a row, or null when the row is billed as Qty x Rate. */
 function line_total_sqft($uom,$length,$height,$qty,$unit='Feet'){
  if(!$this->is_sqft_uom($uom)||trim((string)$length)===''||trim((string)$height)==='')return null;
  $div=['Inch'=>144,'CM'=>929.0304][$unit]??1;
  return round(max(0,(float)$length)*max(0,(float)$height)*max(0,(float)$qty)/$div,3);
 }
 function line_meta_sqft($meta){$m=is_array($meta)?$meta:json_decode((string)$meta,true);return is_array($m)&&isset($m['billing_sqft'])&&$m['billing_sqft']!==''?(float)$m['billing_sqft']:null;}
 /** Row amount before discount and GST. */
 function line_base_amount($qty,$rate,$meta){$sq=$this->line_meta_sqft($meta);return$sq===null?(float)$qty*(float)$rate:round($sq*(float)$rate,2);}
 function line_sqft_text($meta){$sq=$this->line_meta_sqft($meta);return$sq===null?'':rtrim(rtrim(number_format($sq,3,'.',''),'0'),'.');}
}
