<?php
// Describes every table so crud.php can build list/add/edit/delete pages automatically.
// Column format: 'column' => ['Label', 'type', extra...]
// Types: text, textarea, number, date, bool, enum (extra = options), fk (extra = table, label column)
$BG = ['A+','A-','B+','B-','AB+','AB-','O+','O-'];
$ORGANS = ['Kidney','Liver','Heart','Lung','Pancreas','Cornea'];

$TABLES = [
 'users' => ['label'=>'Patients','pk'=>['user_id'],'auto'=>false,'noadd'=>true,'cols'=>[
    'name'=>['Name','text'], 'gender'=>['Gender','enum',['Male','Female']], 'blood_group'=>['Blood group','enum',$BG],
    'risk_warning'=>['Risk warning','text'], 'med_history'=>['Medical history','textarea'],
    'dob'=>['Date of birth','date']]],
 'doctors' => ['label'=>'Doctors','pk'=>['did'],'auto'=>false,'noadd'=>true,'cols'=>[
    'name'=>['Name','text'], 'specialization'=>['Specialization','text']]],
 'hospitals' => ['label'=>'Hospitals','pk'=>['hid'],'auto'=>true,'cols'=>[
    'name'=>['Name','text']]],
 'pharmacies' => ['label'=>'Pharmacies','pk'=>['pid'],'auto'=>true,'cols'=>[
    'online_store'=>['Has online store','bool'], 'inventory'=>['Inventory (items)','number'],
    'hid'=>['Hospital','fk','hospitals','name']]],
 'ambulances' => ['label'=>'Ambulances','pk'=>['aid'],'auto'=>true,'cols'=>[
    'availability'=>['Available','bool'], 'location'=>['Location','text'],
    'emergency_type'=>['Emergency type','text'], 'user_id'=>['Assigned patient','fk','users','name']]],
 'equipment' => ['label'=>'Equipment','pk'=>['eqid'],'auto'=>true,'cols'=>[
    'name'=>['Name','text'],
    'status'=>['Status','enum',['Working','Under maintenance','Out of service']],
    'hid'=>['Hospital','fk','hospitals','name'], 'lost_service'=>['Lost service','bool']]],
 'online_consultancy' => ['label'=>'Online consultancy','pk'=>['oid'],'auto'=>true,'cols'=>[
    'user_id'=>['Patient','fk','users','name'], 'did'=>['Doctor','fk','doctors','name'],
    'urgency'=>['Urgency','enum',['Low','Medium','High','Critical']],
    'issue'=>['Issue','textarea'], 'availability'=>['Available','bool']]],
 'employs' => ['label'=>'Employs','pk'=>['hid','did'],'auto'=>false,'cols'=>[
    'hid'=>['Hospital','fk','hospitals','name'], 'did'=>['Doctor','fk','doctors','name']]],
 'consults' => ['label'=>'Consults','pk'=>['user_id','did'],'auto'=>false,'cols'=>[
    'user_id'=>['Patient','fk','users','name'], 'did'=>['Doctor','fk','doctors','name'],
    'diagnosis'=>['Diagnosis','textarea'], 'recommendation'=>['Recommendation','textarea']]],
 'reviews' => ['label'=>'Reviews','pk'=>['rid'],'auto'=>true,'cols'=>[
    'did'=>['Doctor','fk','doctors','name'], 'hid'=>['Hospital','fk','hospitals','name'],
    'user_id'=>['Reviewer','fk','users','name'], 'rating'=>['Rating (1-5)','number'],
    'comment'=>['Comment','textarea']]],
 'donates' => ['label'=>'Blood donations','pk'=>['id'],'auto'=>true,'cols'=>[
    'user_id'=>['Donor','fk','users','name'], 'hid'=>['Hospital','fk','hospitals','name'],
    'origin'=>['Origin','text'], 'blood'=>['Blood group','enum',$BG],
    'status'=>['Status','ro'], 'donated_at'=>['Donated at','ro']]],
 'receives' => ['label'=>'Blood requests','pk'=>['id'],'auto'=>true,'cols'=>[
    'user_id'=>['Recipient','fk','users','name'], 'hid'=>['Hospital','fk','hospitals','name'],
    'origin'=>['Origin','text'], 'blood'=>['Blood group','enum',$BG],
    'status'=>['Status','ro'], 'requested_at'=>['Requested at','ro'], 'donation_id'=>['Donation #','ro']]],
 'organ_donations' => ['label'=>'Organ donations','pk'=>['id'],'auto'=>true,'cols'=>[
    'user_id'=>['Donor','fk','users','name'], 'hid'=>['Hospital','fk','hospitals','name'],
    'organ'=>['Organ','enum',$ORGANS], 'blood'=>['Blood group','enum',$BG],
    'status'=>['Status','ro'], 'approved_by'=>['Approved by','ro'], 'donated_at'=>['Donated at','ro']]],
 'organ_requests' => ['label'=>'Organ requests','pk'=>['id'],'auto'=>true,'noadd'=>true,'cols'=>[
    'user_id'=>['Patient','fk','users','name'], 'did'=>['Doctor','fk','doctors','name'], 'hid'=>['Hospital','fk','hospitals','name'],
    'organ'=>['Organ','ro'], 'blood'=>['Blood group','ro'],
    'status'=>['Status','ro'], 'requested_at'=>['Requested at','ro'], 'donation_id'=>['Donation #','ro']]],
 'family_of' => ['label'=>'Family','pk'=>['user1_id','user2_id'],'auto'=>false,'cols'=>[
    'user1_id'=>['Person','fk','users','name'], 'user2_id'=>['Family member','fk','users','name']]],
 'allergies' => ['label'=>'Allergies','pk'=>['user_id','allergy'],'auto'=>false,'cols'=>[
    'user_id'=>['User','fk','users','name'], 'allergy'=>['Allergy','text']]],
 'vaccines' => ['label'=>'Vaccines','pk'=>['user_id','vaccine'],'auto'=>false,'cols'=>[
    'user_id'=>['User','fk','users','name'], 'vaccine'=>['Vaccine','text']]],
];
