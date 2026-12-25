<?php
if(!defined('ABSPATH'))exit;
/**
 * Delivery transport details, GRN totals and GRN approval with signature.
 */
trait BSOERP_Delivery_Grn {
 /* ---------- Delivery: transport details ---------- */
 function transport_modes(){return['Vehicle','Courier','Post','Self-Pick up'];}
 function delivery_vehicle_text($h){
  $v=trim((string)($h['vehicle']??''));
  if($v===''&&absint($h['vehicle_id']??0))$v=(string)$this->master_name_by_id(absint($h['vehicle_id']));
  return$v;
 }
 /** Boxes shared by Add Delivery, Edit Delivery and the Update Delivery pop-up. */
 function delivery_transport_fields($h=[],$list_id='delivery-vehicles',$select_class='erp-searchable'){
  $mode=(string)($h['transport_mode']??'');$type=absint($h['transporter_courier_id']??0);
  $o='<label><span>Mode of Transport</span><select name="transport_mode" class="no-search-select"><option value="">Select Mode of Transport</option>';
  foreach($this->transport_modes()as$m)$o.='<option value="'.esc_attr($m).'" '.selected($mode,$m,false).'>'.esc_html($m).'</option>';
  $o.='</select></label><label><span>Type of Transport/Courier</span><div class="select-with-add"><select name="transporter_courier_id" class="quick-add-select '.esc_attr($select_class).'" data-master-type="transporters-courier"><option value="0">Select Type of Transport/Courier</option>';
  $found=!$type;
  foreach($this->master_options('transporters-courier')as$t){if((int)$t->id===$type)$found=true;$o.='<option value="'.(int)$t->id.'" '.selected($type,(int)$t->id,false).'>'.esc_html($t->title).'</option>';}
  if(!$found)$o.='<option value="'.$type.'" selected>'.esc_html(($h['transporter_courier']??'')?:$this->master_name_by_id($type)).'</option>';
  $o.='</select>'.$this->quick_add_button('transporters-courier').'</div></label>';
  $o.='<label><span>Vehicle no./Tracking no.</span><input type="text" name="vehicle_no" list="'.esc_attr($list_id).'" maxlength="100" autocomplete="off" value="'.esc_attr($this->delivery_vehicle_text($h)).'"><datalist id="'.esc_attr($list_id).'">';
  foreach($this->master_options('vehicles')as$v)$o.='<option value="'.esc_attr($v->title).'"></option>';
  $o.='</datalist></label>';
  $o.='<label><span>Name of the Person</span><input type="text" name="transport_person" maxlength="150" value="'.esc_attr($h['transport_person']??'').'"></label>';
  $o.='<label><span>Contact No.</span><input type="text" name="transport_contact" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" title="Enter exactly 10 digits" value="'.esc_attr($h['transport_contact']??'').'"></label>';
  $o.='<label><span>Pick-up Point</span><input type="text" name="pickup_point" maxlength="250" value="'.esc_attr($h['pickup_point']??'').'"></label>';
  return$o;
 }
 /** Reads and checks the transport boxes from a submitted delivery form. */
 function delivery_transport_post(){
  $text=function($k){return trim(sanitize_text_field(wp_unslash($_POST[$k]??'')));};
  $mode=$text('transport_mode');if(!in_array($mode,$this->transport_modes(),true))$mode='';
  $contact=$text('transport_contact');if($contact!==''&&!preg_match('/^[0-9]{10}$/',$contact))wp_die('Contact No. must contain exactly 10 digits.');
  $type=absint($_POST['transporter_courier_id']??0);$vehicle=$text('vehicle_no');$vehicle_id=0;
  if($vehicle!=='')foreach($this->master_options('vehicles')as$v)if(strcasecmp(trim((string)$v->title),$vehicle)===0){$vehicle_id=(int)$v->id;break;}
  return['transport_mode'=>$mode,'transporter_courier_id'=>$type,'transporter_courier'=>$type?($this->master_name_by_id($type)?:''):'','vehicle_id'=>$vehicle_id,'vehicle'=>$vehicle,'transport_person'=>$text('transport_person'),'transport_contact'=>$contact,'pickup_point'=>$text('pickup_point')];
 }
 function delivery_transport_pairs($h){
  return['Mode of Transport'=>trim((string)($h['transport_mode']??'')),'Type of Transport/Courier'=>trim((string)($h['transporter_courier']??'')),'Vehicle no./Tracking no.'=>$this->delivery_vehicle_text($h),'Name of the Person'=>trim((string)($h['transport_person']??'')),'Contact No.'=>trim((string)($h['transport_contact']??'')),'Pick-up Point'=>trim((string)($h['pickup_point']??''))];
 }
 function delivery_transport_html($h){
  $o='';foreach($this->delivery_transport_pairs($h)as$k=>$v)if($v!=='')$o.='<span><b>'.esc_html($k).':</b> '.esc_html($v).'</span>';
  return$o===''?'':'<div class="delivery-transport-info">'.$o.'</div>';
 }
 /** Transport lines of the Dispatch PDF, two per row. Returns drawing commands and the next y. */
 function delivery_transport_pdf($h,$txt,$x,$y,$width){
  $c='';$col=0;$row_h=0;$cw=$width/2;
  foreach($this->delivery_transport_pairs($h)as$k=>$v){if($v==='')continue;
   $lines=$this->pdf_wrap_lines($k.': '.$v,$cw-8,10);
   foreach($lines as$i=>$ln)$c.=$txt('F1',10,$x+$col*$cw,$y-$i*13,$ln);
   $row_h=max($row_h,count($lines)*13+3);
   if($col===1){$y-=$row_h;$row_h=0;$col=0;}else$col=1;
  }
  if($col===1)$y-=$row_h;
  return[$c,$y];
 }

 /* ---------- GRN: amounts ---------- */
 /** Amounts from received quantity, rate and GST %. Works for GRNs saved before GST was added. */
 function grn_calc($lines){
  $received=0;foreach($lines as$l)$received+=(float)$l->received_qty;
  $out=['lines'=>[],'subtotal'=>0.0,'gst'=>0.0,'total'=>0.0];
  foreach($lines as$k=>$l){
   $m=json_decode((string)($l->meta??''),true);$gp=is_array($m)?(float)($m['gst_percent']??0):0;
   $qty=$received>0?(float)$l->received_qty:(float)$l->qty;$base=round($qty*(float)$l->rate,2);$gst=round($base*$gp/100,2);
   $out['lines'][$k]=['qty'=>$qty,'rate'=>(float)$l->rate,'gst_percent'=>$gp,'gst'=>$gst,'amount'=>$base+$gst];
   $out['subtotal']+=$base;$out['gst']+=$gst;
  }
  $out['total']=round($out['subtotal']+$out['gst'],2);return$out;
 }

 /* ---------- GRN: approval ---------- */
 function grn_approval($meta){
  $by=absint($meta['grn_approved_by']??0);$at=trim((string)($meta['grn_approved_at']??''));
  return['by'=>$by,'name'=>$by?($this->task_user_display_name($by)?:''):'','approved'=>$by&&$at!=='','at'=>$at,'signature'=>$at!==''?absint($meta['grn_signature_id']??0):0];
 }
 function grn_user_signature_id($master_user_id){
  global$wpdb;$id=absint($master_user_id);if(!$id)return 0;
  $m=json_decode((string)$wpdb->get_var($wpdb->prepare("SELECT meta FROM {$this->t('records')} WHERE id=%d AND module='master' AND record_type IN ('user','users')",$id)),true);
  return is_array($m)?absint($m['signature']??0):0;
 }
 function grn_can_approve($r,$meta){
  $a=$this->grn_approval($meta);
  return$r&&$r->record_type==='grn'&&$r->status!=='Canceled'&&$a['by']&&!$a['approved']&&$a['by']===(int)$this->current_master_user_id();
 }
 function grn_approve_url($id){return wp_nonce_url(admin_url('admin-post.php?action=bsoerp_approve_grn&id='.(int)$id),'bsoerp_approve_grn_'.(int)$id);}
 function grn_status_html($meta){
  $a=$this->grn_approval($meta);if(!$a['by'])return'';
  return$a['approved']?'<span class="status completed">Approved</span>':'<span class="status pending-approval">Pending</span>';
 }
 function grn_totals_fields($id){
  global$wpdb;$lines=$id?$wpdb->get_results($wpdb->prepare("SELECT * FROM {$this->t('line_items')} WHERE record_id=%d",$id)):[];$t=$this->grn_calc($lines);
  echo'<div class="quotation-summary-fields grn-summary-fields">';
  foreach(['subtotal'=>'Amount','gst'=>'GST','total'=>'Total Amount']as$k=>$label)echo'<label><span>'.esc_html($label).'</span><input type="number" step="0.01" class="erp-readonly quotation-summary-field grn-'.$k.'" value="'.esc_attr(number_format($t[$k],2,'.','')).'" readonly tabindex="-1"></label>';
  echo'</div>';
 }
 function grn_approval_fields($r,$meta){
  $a=$this->grn_approval($meta);
  echo'<div class="form-grid grn-approval-grid"><label><span>Approved By</span><select class="erp-searchable" data-alpha="1" name="grn_approved_by"><option value="0">Select User</option>';
  foreach($this->filtered_user_options('grn:grn_approved_by',$a['by'])as$u)echo'<option value="'.(int)$u->id.'" '.selected($a['by'],(int)$u->id,false).'>'.esc_html($u->title).'</option>';
  echo'</select></label><div class="grn-signature-field"><span>Approved Signature</span><div class="grn-signature-box">';
  if($a['approved']){
   $img=$a['signature']?wp_get_attachment_image_url($a['signature'],'medium'):'';
   if($img)echo'<img src="'.esc_url($img).'" alt="Approved Signature">';
   echo'<small>Approved by '.esc_html($a['name']).' on '.esc_html(date_i18n('d/m/Y h:i A',strtotime($a['at']))).'</small>';
  }elseif($this->grn_can_approve($r,$meta)){
   if($this->grn_user_signature_id($a['by']))echo'<a class="btn primary grn-approve-btn" href="'.esc_url($this->grn_approve_url($r->id)).'" onclick="return confirm(\'Approve this GRN? Your signature will be added.\')">✓ Approve GRN</a><small>Save any changes before approving.</small>';
   else echo'<small>Your signature is not uploaded. Add it in Master &rarr; Users, then approve.</small>';
  }else echo'<small>'.($a['by']&&$r?'Pending approval by '.esc_html($a['name']).'.':'The signature appears after the selected person logs in and approves.').'</small>';
  echo'</div></div></div>';
  if($a['approved'])echo'<p class="grn-reapprove-note">If this GRN is edited and saved, it must be approved again.</p>';
 }
 function approve_grn(){
  if(!is_user_logged_in()||!current_user_can('bsoerp_access'))wp_die('Access denied');
  $id=absint($_GET['id']??0);if(!$id||!wp_verify_nonce($_GET['_wpnonce']??'','bsoerp_approve_grn_'.$id))wp_die('Invalid request');
  global$wpdb;$r=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->t('records')} WHERE id=%d AND module='grn' AND record_type='grn'",$id));if(!$r)wp_die('GRN not found.');
  $meta=json_decode((string)$r->meta,true);if(!is_array($meta))$meta=[];
  if($this->grn_approval($meta)['approved'])wp_die('This GRN is already approved.');
  if(!$this->grn_can_approve($r,$meta))wp_die('Only the person selected in Approved By can approve this GRN.');
  $signature=$this->grn_user_signature_id((int)$meta['grn_approved_by']);if(!$signature)wp_die('Your signature is not uploaded. Add it in Master - Users, then approve.');
  $now=current_time('mysql');$meta['grn_approved_at']=wp_date('Y-m-d H:i:s',null,new DateTimeZone('Asia/Kolkata'));$meta['grn_signature_id']=$signature;
  $ok=$wpdb->update($this->t('records'),['meta'=>wp_json_encode($meta),'approved_by'=>get_current_user_id(),'approved_at'=>$now,'updated_at'=>$now],['id'=>$id]);if($ok===false)wp_die('Unable to approve the GRN.');
  $this->activity($id,'grn','Approved',(string)$r->reference_no);
  wp_safe_redirect(add_query_arg('notice','saved',$this->url('grn-master')));exit;
 }

 /* ---------- GRN: Excel ---------- */
 function grn_export_rows($v){
  global$wpdb;$where=["r.module='grn'","r.record_type='grn'"];$args=[];$get=function($k){return sanitize_text_field(wp_unslash($_GET[$k]??''));};$date='/^\d{4}-\d{2}-\d{2}$/';
  if($s=$get('s')){$like='%'.$wpdb->esc_like($s).'%';$where[]="(r.reference_no LIKE %s OR po.reference_no LIKE %s OR sup.title LIKE %s OR r.meta LIKE %s OR r.notes LIKE %s OR EXISTS (SELECT 1 FROM {$this->t('line_items')} sl LEFT JOIN {$this->t('records')} si ON si.id=sl.item_id WHERE sl.record_id=r.id AND (si.title LIKE %s OR sl.description LIKE %s)))";for($n=0;$n<7;$n++)$args[]=$like;}
  if(preg_match($date,$get('date_from'))){$where[]='r.record_date>=%s';$args[]=$get('date_from');}
  if(preg_match($date,$get('date_to'))){$where[]='r.record_date<=%s';$args[]=$get('date_to');}
  if($x=absint($_GET['purchase_order']??0)){$where[]='r.parent_id=%d';$args[]=$x;}
  if($x=absint($_GET['supplier']??0)){$where[]='r.party_id=%d';$args[]=$x;}
  if($x=absint($_GET['receive_by']??0)){$where[]="CAST(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(r.meta,'$.received_by')),'0') AS UNSIGNED)=%d";$args[]=$x;}
  if(preg_match($date,$get('invoice_from'))){$where[]="JSON_UNQUOTE(JSON_EXTRACT(r.meta,'$.invoice_date'))>=%s";$args[]=$get('invoice_from');}
  if(preg_match($date,$get('invoice_to'))){$where[]="JSON_UNQUOTE(JSON_EXTRACT(r.meta,'$.invoice_date'))<=%s";$args[]=$get('invoice_to');}
  $sql="SELECT r.*,po.reference_no po_no,sup.title supplier_name FROM {$this->t('records')} r LEFT JOIN {$this->t('records')} po ON po.id=r.parent_id LEFT JOIN {$this->t('records')} sup ON sup.id=r.party_id WHERE ".implode(' AND ',$where).' ORDER BY r.id DESC';
  $data=$wpdb->get_results($args?$wpdb->prepare($sql,$args):$sql);$rows=[];$d=function($x){return$x?date_i18n('d/m/Y',strtotime($x)):'';};
  foreach($data as$r){
   $m=json_decode((string)$r->meta,true);if(!is_array($m))$m=[];$a=$this->grn_approval($m);
   $lines=$wpdb->get_results($wpdb->prepare("SELECT l.*,i.title item_title FROM {$this->t('line_items')} l LEFT JOIN {$this->t('records')} i ON i.id=l.item_id WHERE l.record_id=%d ORDER BY l.sort_order,l.id",(int)$r->id));$t=$this->grn_calc($lines);
   $head=[$r->reference_no,$d($r->record_date),$r->po_no,$r->supplier_name,$m['invoice_no']??'',$d($m['invoice_date']??''),(float)($m['invoice_amount']??$r->amount)];
   $tail=[$this->task_user_display_name(absint($m['received_by']??0)),$a['name'],$a['by']?($a['approved']?'Approved':'Pending'):'',$r->notes];
   if($v==='grn-master')$rows[]=array_merge($head,[round($t['subtotal'],2),round($t['gst'],2),$t['total']],$tail);
   else foreach($lines as$k=>$l){$c=$t['lines'][$k];$rows[]=array_merge($head,[$l->item_title,$l->description,$c['qty'],$l->uom,$c['rate'],$c['gst_percent'],$c['gst'],$c['amount']],$tail);}
  }
  $mid=$v==='grn-master'?['Amount','GST','Total Amount']:['Item','Description','Qty','UOM','Rate','GST %','GST','Amount'];
  return[array_merge(['GRN No.','Date','Purchase Order','Vendor','Inv No.','Inv Date','Inv Amount'],$mid,['Receive By','Approved By','Approval','GRN Remarks']),$rows];
 }
}
