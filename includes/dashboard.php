<?php
if(!defined('ABSPATH'))exit;
/**
 * Dashboard overview (filters, pending counts, overdue alert, today's work)
 * and the "Received by Customer" tick for courier / post deliveries.
 */
trait BSOERP_Dashboard {
 /** Extra list search: document number or customer name (two %s). */
 function ref_customer_search_sql($p=''){return"{$p}reference_no LIKE %s OR {$p}customer_id IN (SELECT cs.id FROM {$this->t('records')} cs WHERE cs.module='master' AND cs.record_type IN ('customer','customers') AND cs.title LIKE %s)";}
 function dashboard_today(){return wp_date('Y-m-d',null,new DateTimeZone('Asia/Kolkata'));}
 function dashboard_filters(){
  $date=function($k){$v=sanitize_text_field(wp_unslash($_GET[$k]??''));return preg_match('/^\d{4}-\d{2}-\d{2}$/',$v)?$v:'';};
  return['from'=>$date('dash_from'),'to'=>$date('dash_to'),'department'=>absint($_GET['dash_department']??0),'user'=>absint($_GET['dash_user']??0),'s'=>trim(sanitize_text_field(wp_unslash($_GET['dash_s']??'')))];
 }
 /** Collects every list the dashboard needs, with the filters applied. */
 function dashboard_work(){
  global$wpdb;$R=$this->t('records');$f=$this->dashboard_filters();$today=$this->dashboard_today();
  $names=[];foreach($wpdb->get_results("SELECT id,title FROM $R WHERE module='master' AND record_type IN ('customer','customers','vendor','vendors','supplier','suppliers')")as$n)$names[(int)$n->id]=(string)$n->title;
  $dept=null;if($f['department']){$dept=[];foreach($wpdb->get_results("SELECT id,meta FROM $R WHERE module='master' AND record_type IN ('user','users')")as$u){$m=json_decode((string)$u->meta,true);if(is_array($m)&&absint($m['department_id']??0)===$f['department'])$dept[(int)$u->id]=1;}}
  $meta=function($r){$m=json_decode((string)$r->meta,true);return is_array($m)?$m:[];};
  // Who / which party / which text a record is matched on.
  $match=function($users,$parties,$texts)use($f,$dept,$names){
   $users=array_filter(array_map('absint',(array)$users));
   if($f['user']&&!in_array($f['user'],$users,true))return false;
   if($dept!==null&&!array_filter($users,fn($u)=>isset($dept[$u])))return false;
   if($f['s']!==''){foreach((array)$parties as$p)$texts[]=$names[absint($p)]??'';$hit=false;foreach($texts as$t)if($t!==null&&mb_stripos((string)$t,$f['s'])!==false){$hit=true;break;}if(!$hit)return false;}
   return true;
  };
  $in=function($d)use($f){$d=substr((string)$d,0,10);if(($f['from']||$f['to'])&&$d==='')return false;return(!$f['from']||$d>=$f['from'])&&(!$f['to']||$d<=$f['to']);};
  $has_date=$f['from']||$f['to'];$day=function($d)use($has_date,$in,$today){return$has_date?$in($d):substr((string)$d,0,10)===$today;};
  $w=['tasks'=>[],'leads'=>[],'designs'=>[],'approval'=>[],'recce'=>[],'po'=>[],'grn'=>[],'wo'=>[],'complaints'=>[],'installation'=>[],'track'=>[]];
  $work=['Enquiries'=>0,'Quotation'=>0,'Designs'=>0,'Task'=>0,'Recce'=>0];$pie=['Order'=>0,'In Process'=>0,'Delivered'=>0];$overdue=[];
  $late=function($kind,$r,$due)use(&$overdue,$today){
   $due=substr(trim((string)$due),0,10);if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$due)||$due==='0000-00-00'||$due>=$today)return;
   $days=(int)round((strtotime($due.' UTC')*-1+strtotime($today.' UTC'))/86400);$o=$overdue[$kind]??['days'=>0,'count'=>0,'ref'=>''];$o['count']++;
   if($days>$o['days']){$o['days']=$days;$o['ref']=(string)$r->reference_no;}$overdue[$kind]=$o;
  };
  foreach($wpdb->get_results("SELECT * FROM $R WHERE module='tasks' AND record_type='task' AND status<>'Canceled'")as$r){
   if(!$match([$r->assigned_to],[$r->customer_id],[$r->reference_no,$r->title]))continue;
   if($day($r->record_date))$work['Task']++;if($in($r->record_date)&&in_array($r->status,['Pending','In Progress'],true))$w['tasks'][]=$r;
  }
  foreach($wpdb->get_results("SELECT * FROM $R WHERE module='leads' AND record_type='lead' AND status<>'Canceled'")as$r){
   if(!$match([$r->assigned_to],[$r->customer_id],[$r->reference_no]))continue;
   if($day($r->record_date))$work['Enquiries']++;if($in($r->record_date)&&$r->status==='In Progress'){$w['leads'][]=$r;$late('Enquiry',$r,$r->due_date);}
  }
  foreach($wpdb->get_results("SELECT * FROM $R WHERE module='recce' AND record_type='recce' AND status<>'Canceled'")as$r){
   if(!$match([$r->assigned_to],[$r->customer_id],[$r->reference_no]))continue;
   if($day($r->record_date))$work['Recce']++;if(!$in($r->record_date))continue;
   $t=$this->recce_totals($r->id,(int)$this->recce_meta_value($r,'no_of_recce',0));if((int)$t['pending']>0)$w['recce'][]=$r;
  }
  foreach($wpdb->get_results("SELECT * FROM $R WHERE module='designs' AND record_type='design' AND status<>'Canceled'")as$r){
   if(!$match([$r->assigned_to],[$r->customer_id],[$r->reference_no]))continue;
   if($day($r->record_date))$work['Designs']++;if(!$in($r->record_date))continue;
   $t=$this->design_totals($r->id,max(0,(int)$this->design_meta_value($r,'design_assigned',0)));
   if((int)$t['pending']>0){$w['designs'][]=$r;$late('Design',$r,$r->due_date);}
   if((string)$this->design_meta_value($r,'approval_required','')==='1'&&(int)$t['completed']>(int)$t['approved']){$w['approval'][]=$r;$late('Client Approval',$r,$r->due_date);}
  }
  foreach($wpdb->get_results("SELECT id,reference_no,record_date,customer_id,created_by FROM $R WHERE module='quotations' AND record_type='quotation' AND status<>'Canceled'")as$r)if($day($r->record_date)&&$match([$r->created_by],[$r->customer_id],[$r->reference_no]))$work['Quotation']++;
  // Purchase orders still open with quantity to receive, and their pending items (GRN).
  $lines=$wpdb->get_results("SELECT l.id line_id,l.qty,r.id,r.reference_no,r.record_date,r.party_id,r.created_by,r.status,r.meta,COALESCE((SELECT SUM(gl.received_qty) FROM {$this->t('line_items')} gl JOIN $R gr ON gr.id=gl.record_id WHERE gl.source_line_id=l.id AND gr.module='grn' AND gr.status<>'Canceled'),0) received FROM {$this->t('line_items')} l JOIN $R r ON r.id=l.record_id WHERE r.module='purchase-orders' AND r.record_type='purchase-order' AND r.status NOT IN ('Canceled','Rejected')");
  foreach($lines as$l){
   if((float)$l->qty-(float)$l->received<=0||!$in($l->record_date))continue;$m=$meta($l);
   if(!$match([$m['request_by']??0,$l->created_by],[$l->party_id],[$l->reference_no]))continue;
   $w['grn'][]=$l;if($l->status!=='Completed')$w['po'][(int)$l->id]=$l;
  }
  foreach($wpdb->get_results("SELECT * FROM $R WHERE module='production' AND record_type='job' AND status IN ('Pending','In Progress','Partly Completed')")as$r){$m=$meta($r);if($in($r->record_date)&&$match([$r->assigned_to],[$r->customer_id,$m['vendor_id']??0],[$r->reference_no]))$w['wo'][]=$r;}
  foreach($wpdb->get_results("SELECT * FROM $R WHERE module='complaints' AND record_type='complaint' AND status='Inprogress'")as$r)if($in($r->record_date)&&$match([$r->assigned_to],[$r->customer_id],[$r->reference_no]))$w['complaints'][]=$r;
  foreach($wpdb->get_results("SELECT * FROM $R WHERE module='installation' AND record_type='installation' AND status IN ('Pending','In Progress','Partly Completed')")as$r)if($in($r->record_date)&&$match([$r->assigned_to],[$r->customer_id,$r->party_id],[$r->reference_no]))$w['installation'][]=$r;
  foreach($wpdb->get_results("SELECT * FROM $R WHERE module='orders' AND record_type='order' AND status NOT IN ('Canceled','Rejected')")as$r){
   $m=$meta($r);
   if($match([$r->created_by],[$r->customer_id],[$r->reference_no])){
    if($day($r->record_date))$pie['Order']++;
    if($in($r->record_date)&&in_array($r->status,['Pending','In Progress'],true)){$pie['In Process']++;$late('Order',$r,$m['order_delivery_date']??'');}
   }
   foreach((array)($m['delivery_history']??[])as$h){
    if(!is_array($h)||!$match([$h['delivered_by']??0],[$r->customer_id],[$r->reference_no,$h['dispatch_no']??'']))continue;
    if($day($h['delivery_date']??''))$pie['Delivered']++;
    if($this->delivery_needs_tracking($h)&&$in($h['delivery_date']??''))$w['track'][]=$h;
   }
  }
  return['filters'=>$f,'today'=>$today,'pending'=>$w,'work'=>$work,'pie'=>$pie,'overdue'=>$overdue];
 }
 /** Pending records counted by the assigned employee, for the employee charts. */
 function dashboard_by_employee($rows,$slug,$param){
  $o=[];foreach($rows as$r){$id=(int)$r->assigned_to;if(!isset($o[$id]))$o[$id]=['label'=>$this->task_user_display_name($id)?:'Unassigned','value'=>0,'url'=>add_query_arg($param,$id,$this->url($slug))];$o[$id]['value']++;}
  return array_values($o);
 }
 /** Opens a list with the dashboard filters that the list itself supports. */
 function dashboard_link($slug,$user_param='',$dates=false,$extra=[]){
  $f=$this->dashboard_filters();$a=$extra;if($f['s']!=='')$a['erp_search']=$f['s'];if($user_param&&$f['user'])$a[$user_param]=$f['user'];
  if($dates){if($f['from'])$a['date_from']=$f['from'];if($f['to'])$a['date_to']=$f['to'];}
  return add_query_arg(array_map('rawurlencode',array_map('strval',$a)),$this->url($slug));
 }
 function dashboard_pie_svg($pie){
  $total=array_sum($pie);$colors=['#c5cbd5','#2f5fb3','#20262e'];$ink=['#20262e','#ffffff','#ffffff'];
  if(!$total)return'<div class="dash-empty">No data for this date</div>';
  $s='<svg viewBox="0 0 200 200" role="img" aria-label="Order, In Process and Delivered">';$a=-M_PI/2;$i=0;$t='';
  foreach($pie as$k=>$v){
   if($v>0){$b=$a+2*M_PI*$v/$total;$title='<title>'.esc_html($k.': '.$v).'</title>';
    if($v===$total)$s.='<circle cx="100" cy="100" r="92" fill="'.$colors[$i].'">'.$title.'</circle>';
    else$s.=sprintf('<path d="M100 100L%.2F %.2FA92 92 0 %d 1 %.2F %.2FZ" fill="%s" stroke="#fff" stroke-width="2">%s</path>',100+92*cos($a),100+92*sin($a),($b-$a)>M_PI?1:0,100+92*cos($b),100+92*sin($b),$colors[$i],$title);
    $mid=($a+$b)/2;$rad=$v===$total?0:58;if($v/$total>=.05)$t.=sprintf('<text x="%.2F" y="%.2F" text-anchor="middle" dominant-baseline="central" font-size="17" font-weight="700" fill="%s">%d</text>',100+$rad*cos($mid),100+$rad*sin($mid),$ink[$i],$v);
    $a=$b;}
   $i++;
  }
  $s.=$t.'</svg><ul class="dash-legend">';$i=0;foreach($pie as$k=>$v){$s.='<li><i style="background:'.$colors[$i].'"></i>'.esc_html($k).' <b>'.(int)$v.'</b></li>';$i++;}
  return$s.'</ul>';
 }
 function dashboard_overview($d){
  $f=$d['filters'];$w=$d['pending'];$fmt=function($x){return date_i18n('d-m-Y',strtotime($x));};
  $range=$f['from']&&$f['to']?($f['from']===$f['to']?$fmt($f['from']):$fmt($f['from']).' to '.$fmt($f['to'])):($f['from']?'From '.$fmt($f['from']):($f['to']?'Up to '.$fmt($f['to']):$fmt($d['today'])));
  $url=$this->url('dashboard');$page_id=url_to_postid($url);
  echo'<div class="dash-top"><section class="dash-box dash-filters"><h3>Filters &amp; Search</h3><form method="get" action="'.esc_url($url).'">';if($page_id)echo'<input type="hidden" name="page_id" value="'.(int)$page_id.'">';
  echo'<label><span>Date From</span><input type="date" name="dash_from" value="'.esc_attr($f['from']).'"></label><label><span>Date To</span><input type="date" name="dash_to" value="'.esc_attr($f['to']).'"></label>';
  foreach(['dash_department'=>['Department','departments','All Departments','department'],'dash_user'=>['User/Employee','users','All Employees','user']]as$name=>$c){echo'<label><span>'.esc_html($c[0]).'</span><select class="erp-searchable" name="'.esc_attr($name).'"><option value="0">'.esc_html($c[2]).'</option>';foreach($this->master_options($c[1])as$o)echo'<option value="'.(int)$o->id.'" '.selected($f[$c[3]],(int)$o->id,false).'>'.esc_html($o->title).'</option>';echo'</select></label>';}
  echo'<label class="dash-wide"><span>Search</span><input type="search" name="dash_s" value="'.esc_attr($f['s']).'" placeholder="Customer name or document no."></label><div class="dash-wide dash-filter-actions"><button class="btn primary" type="submit">Filter</button><a class="btn" href="'.esc_url($url).'">Clear</a></div></form></section>';
  echo'<div class="dash-stack">';
  foreach([['Delivery Need to Track','Sent by courier or post',count($w['track']),$this->dashboard_link('delivered-orders','',true,['track'=>1])],['Complaints/ Repairs','Pending',count($w['complaints']),$this->dashboard_link('complaints-pending','assigned_to',true)],['Installations Pending','Pending',count($w['installation']),$this->dashboard_link('pending-installation')]]as$c)echo'<a class="dash-box dash-wide-kpi" href="'.esc_url($c[3]).'"><h3>'.esc_html($c[0]).'</h3><div><span>'.esc_html($c[1]).'</span><strong>'.(int)$c[2].'</strong></div></a>';
  echo'</div><section class="dash-box dash-pending"><h3>Pending Work Overview</h3><div class="dash-kpis">';
  foreach([['Enquiries',count($w['leads']),$this->dashboard_link('leads-in-progress','assigned_to')],['Designs',count($w['designs']),$this->dashboard_link('designs-in-progress','designer')],['Approval',count($w['approval']),$this->dashboard_link('designs-pending-approval','designer')],['Work Order',count($w['wo']),$this->dashboard_link('work-orders-in-progress','',true)],['PO',count($w['po']),$this->dashboard_link('po-in-progress','',true)],['GRN',count($w['grn']),$this->url('add-grn')],['Task',count($w['tasks']),$this->dashboard_link('tasks-in-progress','assigned_to')],['Recce',count($w['recce']),$this->dashboard_link('recce-in-progress','assigned_to')]]as$c)echo'<a class="dash-kpi" href="'.esc_url($c[2]).'"><span>'.esc_html($c[0]).'</span><strong>'.(int)$c[1].'</strong></a>';
  echo'</div></section></div><div class="dash-charts"><section class="dash-box"><h3>Overdue Work Alert</h3><div class="dash-body"><h4>No. of Days Overdue <small>(most delayed)</small></h4>';
  $max=1;foreach($d['overdue']as$o)$max=max($max,$o['days']);
  foreach(['Enquiry'=>'leads-in-progress','Order'=>'orders-in-progress','Design'=>'designs-in-progress','Client Approval'=>'designs-pending-approval']as$k=>$slug){
   $o=$d['overdue'][$k]??['days'=>0,'count'=>0,'ref'=>''];$href=$o['ref']!==''?add_query_arg('erp_search',rawurlencode($o['ref']),$this->url($slug)):$this->url($slug);
   echo'<a class="dash-hbar" href="'.esc_url($href).'" title="'.esc_attr($o['count']?$k.': '.$o['count'].' overdue, most delayed '.$o['ref']:$k.': nothing overdue').'"><span>'.esc_html($k).'</span><div><i style="width:'.($o['days']?max(2,round($o['days']/$max*100,1)):0).'%"></i></div><b>'.(int)$o['days'].'</b></a>';
  }
  echo'<p class="dash-note">Click a bar to open the most delayed one.</p></div></section><section class="dash-box dash-today"><h3>'.($f['from']||$f['to']?'Work Overview':'Today\'s Work Overview').'</h3><div class="dash-today-grid"><div class="dash-body dash-pie"><h4>'.esc_html($range).'</h4>'.$this->dashboard_pie_svg($d['pie']).'</div><div class="dash-body"><h4>'.esc_html($range).'</h4><div class="dash-vbars">';
  $max=max(1,max($d['work']));$slugs=['Enquiries'=>'leads-master','Quotation'=>'quotation-master','Designs'=>'design-master','Task'=>'tasks-master','Recce'=>'recce-master'];
  foreach($d['work']as$k=>$v)echo'<a href="'.esc_url($this->url($slugs[$k])).'" title="'.esc_attr($k.': '.$v).'"><b>'.(int)$v.'</b><div><i style="height:'.($v?max(3,round($v/$max*100,1)):0).'%"></i></div><span>'.esc_html($k).'</span></a>';
  echo'</div></div></div></section></div>';
 }

 /* ---------- Courier / post deliveries: Received by Customer ---------- */
 function delivery_is_tracked_mode($h){return in_array((string)($h['transport_mode']??''),['Courier','Post'],true);}
 function delivery_needs_tracking($h){return$this->delivery_is_tracked_mode($h)&&trim((string)($h['customer_received_at']??''))==='';}
 function delivery_received_text($h){if(!$this->delivery_is_tracked_mode($h))return'';$at=trim((string)($h['customer_received_at']??''));return$at===''?'Pending':'Received '.date_i18n('d/m/Y',strtotime($at));}
 function delivery_received_html($order_id,$h){
  if(!$this->delivery_is_tracked_mode($h))return'';$got=!$this->delivery_needs_tracking($h);$no=(string)($h['dispatch_no']??'');
  $url=wp_nonce_url(add_query_arg(['action'=>'bsoerp_delivery_received','id'=>(int)$order_id,'dispatch_no'=>rawurlencode($no),'received'=>$got?0:1],admin_url('admin-post.php')),'bsoerp_delivery_received_'.(int)$order_id);
  return'<a class="delivery-received-tick'.($got?' is-received':'').'" role="checkbox" aria-checked="'.($got?'true':'false').'" title="'.($got?'Click to remove the tick':'Tick when the customer has received it').'" href="'.esc_url($url).'"><i>'.($got?'✓':'').'</i>'.esc_html($got?date_i18n('d/m/Y',strtotime($h['customer_received_at'])):'Not received').'</a>';
 }
 function save_delivery_received(){
  $id=absint($_GET['id']??0);
  if(!is_user_logged_in()||!current_user_can('bsoerp_access')||!$this->can_view_slug('delivered-orders'))wp_die('Access denied');
  if(!$id||!wp_verify_nonce($_GET['_wpnonce']??'','bsoerp_delivery_received_'.$id))wp_die('Invalid request');
  global$wpdb;$no=sanitize_text_field(wp_unslash($_GET['dispatch_no']??''));$got=!empty($_GET['received']);
  $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->t('records')} WHERE id=%d AND module='orders' AND record_type='order'",$id));if(!$r)wp_die('Order not found.');
  $m=json_decode((string)$r->meta,true);if(!is_array($m))$m=[];$found=false;
  foreach((array)($m['delivery_history']??[])as$i=>$h)if($no!==''&&(string)($h['dispatch_no']??'')===$no){
   if($got){$m['delivery_history'][$i]['customer_received_at']=wp_date('Y-m-d H:i:s',null,new DateTimeZone('Asia/Kolkata'));$m['delivery_history'][$i]['customer_received_by']=(int)$this->current_master_user_id();}
   else unset($m['delivery_history'][$i]['customer_received_at'],$m['delivery_history'][$i]['customer_received_by']);$found=true;break;
  }
  if(!$found)wp_die('Delivery record not found.');
  if($wpdb->update($this->t('records'),['meta'=>wp_json_encode($m)],['id'=>$id])===false)wp_die('Unable to update the delivery.');
  $this->activity($id,'orders',$got?'Delivery Received by Customer':'Delivery Received Tick Removed',$no);
  wp_safe_redirect(wp_get_referer()?:$this->url('delivered-orders'));exit;
 }
}
