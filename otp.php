<?php
// index.html-er pashe, PHP hosting-e rakhun. Ei file-er key kauke deben na.
define('WA_KEY', getenv('WA_KEY') ?: '');
define('SITE_URL', getenv('SITE_URL') ?: '');
define('FB_KEY', getenv('FB_KEY') ?: '');
define('SECRET', getenv('OTP_SECRET') ?: '');

header('Content-Type: application/json');
header('Cache-Control: no-store');
// shudhu apnar main site theke call kora jabe
header('Access-Control-Allow-Origin: '.rtrim(getenv('ALLOW_ORIGIN')?:'', '/'));
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: POST');
if($_SERVER['REQUEST_METHOD']==='OPTIONS'){http_response_code(204);exit;}
function out($a,$c=200){http_response_code($c);echo json_encode($a);exit;}
function post($url,$body,$head=[]){
  $h=curl_init($url);
  curl_setopt_array($h,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>20,
    CURLOPT_HTTPHEADER=>array_merge(['Content-Type: application/json'],$head),CURLOPT_POSTFIELDS=>json_encode($body)]);
  $r=curl_exec($h);$c=curl_getinfo($h,CURLINFO_HTTP_CODE);curl_close($h);
  return [$c,json_decode((string)$r,true)?:[]];
}
function limit($key,$max,$secs){
  $f=sys_get_temp_dir().'/otp_'.hash('sha256',SECRET.$key);
  $h=fopen($f,'c+');flock($h,LOCK_EX);
  $t=array_filter(json_decode(stream_get_contents($h),true)?:[],fn($x)=>$x>time()-$secs);
  if(count($t)>=$max) out(['error'=>'Too many tries. Please try again later.'],429);
  $t[]=time();ftruncate($h,0);rewind($h);fwrite($h,json_encode(array_values($t)));fclose($h);
}
if(!WA_KEY||!FB_KEY||strlen(SECRET)<20) out(['error'=>'Server settings are missing'],500);
if($_SERVER['REQUEST_METHOD']!=='POST'&&isset($_GET['ping'])) out(['ok'=>true]);
if($_SERVER['REQUEST_METHOD']!=='POST') out(['error'=>'POST only'],405);
$in=json_decode(file_get_contents('php://input'),true)?:[];
$phone=preg_replace('/\D/','',$in['phone']??'');
if(strlen($phone)<10||strlen($phone)>15) out(['error'=>'Invalid phone number'],400);
$wa=['X-API-Key: '.WA_KEY,'X-Site-Url: '.SITE_URL];
$api='https://app.waloops.com/api/otp/';

if(($in['action']??'')==='send'){
  limit('gap'.$phone,1,45);
  limit('ph'.$phone,5,3600);
  limit('ip'.trim(explode(',',$_SERVER['HTTP_X_FORWARDED_FOR']??$_SERVER['REMOTE_ADDR']??'')[0]),10,3600);
  [$c,$d]=post($api.'send.php',['phone'=>$phone,'purpose'=>'login'],$wa);
  if($c>=300||$c==0||isset($d['error'])||($d['success']??true)===false) out(['error'=>$d['error']??'Could not send OTP'],502);
  out(['ok'=>true]);
}
if(($in['action']??'')==='verify'){
  limit('try'.$phone,6,600);
  [$c,$d]=post($api.'verify.php',['phone'=>$phone,'code'=>preg_replace('/\D/','',$in['code']??'')],$wa);
  if(($d['verified']??false)!==true) out(['error'=>$d['error']??'Wrong OTP'],401);
  // OTP thik: ei number-er Firebase account-e login
  $cred=['email'=>$phone.'@phone.example.com','password'=>hash_hmac('sha256',$phone,SECRET),'returnSecureToken'=>true];
  $fb='https://identitytoolkit.googleapis.com/v1/accounts:';
  [$c,$u]=post($fb.'signInWithPassword?key='.FB_KEY,$cred);
  if($c!==200) [$c,$u]=post($fb.'signUp?key='.FB_KEY,$cred);
  if($c!==200) out(['error'=>'Could not log in'],502);
  out(['user'=>$u]);
}
out(['error'=>'Bad request'],400);
