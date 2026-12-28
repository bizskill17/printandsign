<?php
if(!defined('ABSPATH'))exit;
/**
 * Loads repeated data once per page instead of once per record.
 */
trait BSOERP_Performance {
 private $perf_schema=[];
 private $perf_updates=[];
 private $perf_update_calls=[];
 private $perf_names=[];
 private $perf_lines=null;
 private $perf_current_master=[];
 private $perf_urls_primed=false;

 /** True only the first time in a request, so table structure is not checked again for every record. */
 function schema_check_due($key){if(isset($this->perf_schema[$key]))return false;return$this->perf_schema[$key]=true;}
 /** Screens only read data, so what they load can be reused. Saving, exports and cron always read fresh data. */
 function perf_is_screen(){return($_SERVER['REQUEST_METHOD']??'')==='GET'&&!is_admin()&&!wp_doing_cron()&&!wp_doing_ajax()&&!(defined('REST_REQUEST')&&REST_REQUEST);}
 /** Update rows of one design / recce. From the third record on a screen, all rows are loaded in one query. */
 function update_rows($table,$column,$fields,$id){
  global$wpdb;$id=absint($id);
  if(!isset($this->perf_updates[$table])){
   $this->perf_update_calls[$table]=($this->perf_update_calls[$table]??0)+1;
   if($this->perf_update_calls[$table]<3||!$this->perf_is_screen())return$wpdb->get_results($wpdb->prepare("SELECT $fields FROM {$this->t($table)} WHERE $column=%d ORDER BY id ASC",$id));
   $map=[];foreach((array)$wpdb->get_results("SELECT $column perf_parent,$fields FROM {$this->t($table)} ORDER BY id ASC")as$r)$map[(int)$r->perf_parent][]=$r;
   $this->perf_updates[$table]=$map;
  }
  return$this->perf_updates[$table][$id]??[];
 }
 function prime_master_names($ids){
  global$wpdb;$ids=array_values(array_unique(array_filter(array_map('absint',(array)$ids),fn($i)=>$i&&!isset($this->perf_names[$i]))));
  foreach(array_chunk($ids,500)as$part){foreach($part as$i)$this->perf_names[$i]='';foreach($wpdb->get_results("SELECT id,title FROM {$this->t('records')} WHERE id IN (".implode(',',$part).')')as$r)$this->perf_names[(int)$r->id]=(string)$r->title;}
 }
 /** Item rows of many orders, grouped by order. */
 function order_lines_by_order($ids){
  global$wpdb;$map=[];
  foreach(array_chunk(array_values(array_unique(array_filter(array_map('absint',(array)$ids)))),500)as$part)
   foreach($wpdb->get_results("SELECT l.id,l.record_id,l.item_id,l.description,l.qty,l.delivered_qty,l.uom,l.rate,l.amount,i.title item_title FROM {$this->t('line_items')} l LEFT JOIN {$this->t('records')} i ON i.id=l.item_id WHERE l.record_id IN (".implode(',',$part).") ORDER BY l.sort_order,l.id")as$r)$map[(int)$r->record_id][]=$r;
  return$map;
 }
 function prime_order_lines($ids){if($this->perf_is_screen())$this->perf_lines=($this->perf_lines??[])+$this->order_lines_by_order($ids)+array_fill_keys(array_map('absint',(array)$ids),[]);}
 /** Loads all ERP pages in one query, because the menu links to every one of them. */
 function prime_page_urls($pages){if($this->perf_urls_primed)return;$this->perf_urls_primed=true;$ids=array_values(array_filter(array_map('absint',(array)$pages)));if($ids&&function_exists('_prime_post_caches'))_prime_post_caches($ids,false,false);}
}
