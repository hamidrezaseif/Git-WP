<?php
/**
 * Plugin Name: WP GitHub Connect
 * Description: GitHub OAuth, repository file management, and WordPress plugin/theme deployment with backups and rollback.
 * Version: 1.4.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: Hamidreza Seif
 * License: GPL-2.0-or-later
 * Text Domain: wp-github-connect
 */
if (!defined('ABSPATH')) exit;

final class WPGC_V1 {
 const OPT='wpgc_v1_settings', PAGE='wp-github-connect', MAX_FILE=1048576, MAX_ZIP=52428800;
 function __construct(){
  add_action('admin_menu',[$this,'menu']); add_action('admin_init',[$this,'oauth_callback']); add_action('admin_init',[$this,'maybe_start_oauth'],1); add_action('admin_head',[$this,'styles']);
  foreach(['save_settings','connect','disconnect','save_file','create_file','delete_file','deploy','rollback'] as $a) add_action('admin_post_wpgc_'.$a,[$this,$a]);
 }
 private function s(){return wp_parse_args(get_option(self::OPT,[]),['client_id'=>'','client_secret'=>'','token'=>'','repo'=>'','branch'=>'main','last_deploy'=>'']);}
 private function patch($p){update_option(self::OPT,array_merge($this->s(),$p),false);}
 private function token(){return $this->dec($this->s()['token']);}
 private function enc($v){if(!$v)return ''; if(!function_exists('openssl_encrypt'))return 'p:'.$v; $iv=random_bytes(16);return 'e:'.base64_encode($iv.openssl_encrypt($v,'aes-256-cbc',hash('sha256',wp_salt('auth'),true),OPENSSL_RAW_DATA,$iv));}
 private function dec($v){if(strpos((string)$v,'p:')===0)return substr($v,2);if(strpos((string)$v,'e:')!==0||!function_exists('openssl_decrypt'))return ''; $b=base64_decode(substr($v,2),true);return $b&&strlen($b)>16?(string)openssl_decrypt(substr($b,16),'aes-256-cbc',hash('sha256',wp_salt('auth'),true),OPENSSL_RAW_DATA,substr($b,0,16)):'';}
 private function ok(){if(!current_user_can('manage_options'))wp_die('Forbidden');}
 private function verify($a){$this->ok();check_admin_referer('wpgc_'.$a);}
 private function url($q=[]){return add_query_arg(array_merge(['page'=>self::PAGE],$q),admin_url('admin.php'));}
 private function form($a){echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="wpgc_'.$a.'">';wp_nonce_field('wpgc_'.$a);}
 private function msg($m,$t='success'){echo '<div class="notice notice-'.esc_attr($t).'"><p>'.esc_html($m).'</p></div>';}
 function styles(){
  if(($_GET['page']??'')!==self::PAGE)return;
  echo '<style>
  .wpgc-shell{max-width:1180px;margin:22px 20px 40px 0;color:#172033}
  .wpgc-hero{position:relative;overflow:hidden;border-radius:20px;padding:30px 34px;background:linear-gradient(120deg,#101827 0%,#172b4d 55%,#263d68 100%);color:#fff;box-shadow:0 16px 38px rgba(15,23,42,.16);margin:18px 0 24px}
  .wpgc-hero:after{content:"";position:absolute;width:270px;height:270px;border:1px solid rgba(255,255,255,.13);border-radius:50%;right:-55px;top:-135px;box-shadow:0 0 0 28px rgba(255,255,255,.035),0 0 0 58px rgba(255,255,255,.025)}
  .wpgc-hero h1{color:#fff;font-size:26px;margin:0 0 8px;position:relative;z-index:1}.wpgc-hero p{color:#cbd5e1;font-size:14px;margin:0;position:relative;z-index:1}
  .wpgc-card{background:#fff;border:1px solid #e5eaf1;border-radius:16px;padding:22px 24px;margin:18px 0;box-shadow:0 5px 18px rgba(15,23,42,.045)}
  .wpgc-card h2{font-size:18px;margin:0 0 16px;color:#172033}.wpgc-card h3{font-size:15px;margin:22px 0 12px}
  .wpgc-status{display:flex;align-items:center;gap:16px;border:1px solid #bbf7d0;background:linear-gradient(110deg,#f0fdf4,#fff);border-radius:16px;padding:18px 20px;margin:18px 0;animation:wpgc-rise .45s ease both}
  .wpgc-avatar{width:54px;height:54px;border-radius:50%;border:3px solid #fff;box-shadow:0 0 0 1px #bbf7d0;object-fit:cover}.wpgc-status-main{flex:1;min-width:0}.wpgc-status-title{font-size:15px;font-weight:700;color:#166534}.wpgc-status-sub{color:#64748b;font-size:13px;margin-top:4px}.wpgc-live{display:inline-block;width:9px;height:9px;border-radius:50%;background:#22c55e;margin-left:7px;box-shadow:0 0 0 0 rgba(34,197,94,.55);animation:wpgc-pulse 1.8s infinite}
  .wpgc-pill{display:inline-flex;align-items:center;border-radius:99px;background:#dcfce7;color:#166534;padding:6px 11px;font-size:12px;font-weight:700;white-space:nowrap}
  .wpgc-card .form-table th{width:190px;padding:14px 10px 14px 0}.wpgc-card input[type=text],.wpgc-card input[type=password],.wpgc-card input:not([type]),.wpgc-card select,.wpgc-card textarea{border:1px solid #d8e0ea;border-radius:9px;padding:9px 11px;max-width:100%;box-shadow:none}.wpgc-card input:focus,.wpgc-card select:focus,.wpgc-card textarea:focus{border-color:#647cf4;box-shadow:0 0 0 3px rgba(99,102,241,.12)}
  .wpgc-card .button{border-radius:9px;padding:3px 15px;min-height:34px}.wpgc-card .button-primary{background:#4f46e5;border-color:#4f46e5}.wpgc-card .button-primary:hover{background:#4338ca}
  .wpgc-card table.widefat{border:1px solid #e5eaf1;border-radius:10px;overflow:hidden;box-shadow:none}.wpgc-card table.widefat th{background:#f8fafc}.wpgc-card table.widefat td,.wpgc-card table.widefat th{padding:12px}
  .wpgc-card code{display:inline-block;background:#f1f5f9;padding:9px 12px;border-radius:8px;word-break:break-all}
  .wpgc-card textarea{width:100%;min-height:120px}.wpgc-muted{color:#64748b}.wpgc-divider{height:1px;background:#edf1f5;margin:20px 0}
  @keyframes wpgc-pulse{0%{box-shadow:0 0 0 0 rgba(34,197,94,.5)}70%{box-shadow:0 0 0 9px rgba(34,197,94,0)}100%{box-shadow:0 0 0 0 rgba(34,197,94,0)}}
  @keyframes wpgc-rise{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}
  @media(max-width:782px){.wpgc-shell{margin-right:10px}.wpgc-hero{padding:24px}.wpgc-status{align-items:flex-start;flex-wrap:wrap}.wpgc-card{padding:17px}}
  @media(prefers-reduced-motion:reduce){.wpgc-live,.wpgc-status{animation:none}}
  </style>';
 }
 function menu(){add_menu_page('WP GitHub Connect','GitHub Connect','manage_options',self::PAGE,[$this,'page'],'dashicons-github',58);}
 function save_settings(){
  $this->verify('save_settings');$s=$this->s();$id=sanitize_text_field(wp_unslash($_POST['client_id']??$s['client_id']));$repo=sanitize_text_field(wp_unslash($_POST['repo']??$s['repo']));$branch=sanitize_text_field(wp_unslash($_POST['branch']??'main'));$secret=trim((string)wp_unslash($_POST['client_secret']??''));
  if($repo&&!preg_match('~^[\w.-]+/[\w.-]+$~',$repo))wp_die('Repository must be owner/name.');
  $p=['client_id'=>$id,'repo'=>$repo,'branch'=>$branch?:'main'];if($secret!=='')$p['client_secret']=$this->enc($secret);$this->patch($p);wp_safe_redirect($this->url(['saved'=>1]));exit;
 }
 function maybe_start_oauth(){
  if(!is_admin()||($_GET['page']??'')!==self::PAGE||!isset($_GET['wpgc_start_oauth']))return;
  $this->ok();
  check_admin_referer('wpgc_start_oauth');
  $this->start_oauth();
 }
 private function start_oauth(){
  $s=$this->s();
  $secret=$this->dec($s['client_secret']);
  if(!$s['client_id']||!$secret)wp_die('OAuth credentials are missing or the saved Client Secret cannot be decrypted. Return to settings, save the Client ID and Client Secret again, then retry.');
  $state=wp_generate_password(40,false,false);
  set_transient('wpgc_state_'.get_current_user_id(),$state,10*MINUTE_IN_SECONDS);
  $authorize_url=add_query_arg(['client_id'=>$s['client_id'],'redirect_uri'=>$this->callback(),'scope'=>'repo read:user','state'=>$state],'https://github.com/login/oauth/authorize');
  nocache_headers();
  if(headers_sent($file,$line))wp_die('OAuth redirect blocked: output was sent by '.$file.' on line '.$line.'.');
  if(!wp_redirect($authorize_url,302,'WP GitHub Connect'))wp_die('WordPress blocked the GitHub authorization redirect. Check security or redirect plugins.');
  exit;
 }
 function connect(){
  $this->verify('connect');
  $this->start_oauth();
 }
 private function callback(){return admin_url('admin.php?page='.self::PAGE.'&oauth=callback');}
 function oauth_callback(){
  if(!is_admin()||($_GET['page']??'')!==self::PAGE||($_GET['oauth']??'')!=='callback')return;$this->ok();
  $state=sanitize_text_field(wp_unslash($_GET['state']??''));$expected=get_transient('wpgc_state_'.get_current_user_id());delete_transient('wpgc_state_'.get_current_user_id());
  if(!$state||!$expected||!hash_equals($expected,$state))wp_die('OAuth state check failed. Try connecting again.');
  if(isset($_GET['error']))wp_die('GitHub authorization was cancelled.');$code=sanitize_text_field(wp_unslash($_GET['code']??''));if(!$code)wp_die('Missing GitHub authorization code.');
  $s=$this->s();$r=wp_remote_post('https://github.com/login/oauth/access_token',['timeout'=>20,'headers'=>['Accept'=>'application/json','User-Agent'=>'WP-GitHub-Connect'],'body'=>['client_id'=>$s['client_id'],'client_secret'=>$this->dec($s['client_secret']),'code'=>$code,'redirect_uri'=>$this->callback()]]);
  if(is_wp_error($r))wp_die(esc_html($r->get_error_message()));$d=json_decode(wp_remote_retrieve_body($r),true);if(empty($d['access_token']))wp_die('GitHub token exchange failed. Check OAuth App callback URL and credentials.');
  $this->patch(['token'=>$this->enc(sanitize_text_field($d['access_token']))]);wp_safe_redirect($this->url(['connected'=>1]));exit;
 }
 function disconnect(){$this->verify('disconnect');$this->patch(['token'=>'']);wp_safe_redirect($this->url(['disconnected'=>1]));exit;}
 private function api_all($path){
  $items=[];$page=1;
  do{
   $separator=strpos($path,'?')===false?'?':'&';
   $batch=$this->api('GET',$path.$separator.'per_page=100&page='.$page);
   if(is_wp_error($batch))return $batch;
   if(!is_array($batch))return new WP_Error('github_response','Unexpected GitHub list response.');
   $items=array_merge($items,$batch);$count=count($batch);$page++;
  }while($count===100&&$page<=21);
  return $items;
 }
 private function api($method,$path,$body=null){
  if(!$this->token())return new WP_Error('auth','Connect GitHub first.');
  $a=['method'=>$method,'timeout'=>35,'headers'=>['Accept'=>'application/vnd.github+json','Authorization'=>'Bearer '.$this->token(),'X-GitHub-Api-Version'=>'2022-11-28','User-Agent'=>'WP-GitHub-Connect']];
  if($body!==null){$a['headers']['Content-Type']='application/json';$a['body']=wp_json_encode($body);}
  $r=wp_remote_request('https://api.github.com'.$path,$a);if(is_wp_error($r))return $r;$c=wp_remote_retrieve_response_code($r);$d=json_decode(wp_remote_retrieve_body($r),true);
  if($c<200||$c>=300)return new WP_Error('github','GitHub API '.$c.': '.(is_array($d)?sanitize_text_field($d['message']??'Request failed'):'Request failed'));return $d;
 }
 private function rp($repo=null){$repo=$repo?:$this->s()['repo'];return preg_match('~^[\w.-]+/[\w.-]+$~',$repo)?'/repos/'.$repo:new WP_Error('repo','Select a valid owner/repository.');}
 private function path($p){$p=str_replace('\\','/',trim((string)$p));if(!$p||$p[0]==='/'||strpos($p,"\0")!==false)return new WP_Error('path','Invalid path.');foreach(explode('/',$p) as $x)if($x===''||$x==='.'||$x==='..'||$x[0]==='.')return new WP_Error('path','Hidden or unsafe paths are blocked.');return $p;}
 private function ep($p){return implode('/',array_map('rawurlencode',explode('/',$p)));}
 function save_file(){
  $this->verify('save_file');$p=$this->path(wp_unslash($_POST['path']??''));if(is_wp_error($p))wp_die($p->get_error_message());$c=wp_unslash($_POST['content']??'');$sha=sanitize_text_field(wp_unslash($_POST['sha']??''));if(!$sha||strlen($c)>self::MAX_FILE)wp_die('Invalid file or file exceeds 1 MB.');
  $r=$this->api('PUT',$this->rp().'/contents/'.$this->ep($p),['message'=>'Update '.$p.' via WP GitHub Connect','content'=>base64_encode($c),'sha'=>$sha,'branch'=>$this->s()['branch']]);if(is_wp_error($r))wp_die(esc_html($r->get_error_message()));wp_safe_redirect($this->url(['path'=>dirname($p)==='.'?'':dirname($p),'updated'=>1]));exit;
 }
 function create_file(){
  $this->verify('create_file');$p=$this->path(wp_unslash($_POST['new_path']??''));if(is_wp_error($p))wp_die($p->get_error_message());$c=wp_unslash($_POST['content']??'');if(strlen($c)>self::MAX_FILE)wp_die('File exceeds 1 MB.');
  $r=$this->api('PUT',$this->rp().'/contents/'.$this->ep($p),['message'=>'Create '.$p.' via WP GitHub Connect','content'=>base64_encode($c),'branch'=>$this->s()['branch']]);if(is_wp_error($r))wp_die(esc_html($r->get_error_message()));wp_safe_redirect($this->url(['path'=>dirname($p)==='.'?'':dirname($p),'created'=>1]));exit;
 }
 function delete_file(){
  $this->verify('delete_file');$p=$this->path(wp_unslash($_POST['path']??''));if(is_wp_error($p))wp_die($p->get_error_message());$r=$this->api('DELETE',$this->rp().'/contents/'.$this->ep($p),['message'=>'Delete '.$p.' via WP GitHub Connect','sha'=>sanitize_text_field(wp_unslash($_POST['sha']??'')),'branch'=>$this->s()['branch']]);if(is_wp_error($r))wp_die(esc_html($r->get_error_message()));wp_safe_redirect($this->url(['path'=>dirname($p)==='.'?'':dirname($p),'deleted'=>1]));exit;
 }
 private function target($type,$slug){if(!in_array($type,['plugin','theme'],true)||!preg_match('/^[a-z0-9][a-z0-9._-]{0,79}$/i',$slug))return new WP_Error('target','Invalid deployment target.');$base=$type==='plugin'?WP_PLUGIN_DIR:get_theme_root();$real=realpath($base);if(!$real||is_link($base))return new WP_Error('target','Invalid destination.');return trailingslashit($real).$slug;}
 private function backup_dir(){$doc=realpath($_SERVER['DOCUMENT_ROOT']??ABSPATH);$base=$doc?dirname($doc):dirname(realpath(ABSPATH));$d=trailingslashit($base).'wpgc-private-backups';if(!$base||strpos(wp_normalize_path($d),wp_normalize_path($doc?:ABSPATH).'/')===0)return new WP_Error('backup_path','Could not find a private backup directory outside the web root.');if(!is_dir($d)&&!wp_mkdir_p($d))return new WP_Error('backup_path','Could not create the private backup directory.');if(!is_dir($d)||!is_writable($d))return new WP_Error('backup_path','Private backup directory is not writable.');if(!file_exists($d.'/index.php'))file_put_contents($d.'/index.php',"<?php // Silence is golden.");return $d;}
 private function files($d){$out=[];$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d,FilesystemIterator::SKIP_DOTS));foreach($it as $f)if($f->isFile()&&!$f->isLink())$out[]=str_replace('\\','/',substr($f->getPathname(),strlen($d)+1));return $out;}
 private function backup($dir){if(!is_dir($dir))return '';if(!class_exists('ZipArchive'))return new WP_Error('zip','PHP ZipArchive is required.');$root=$this->backup_dir();if(is_wp_error($root))return $root;$name='wpgc-'.gmdate('Ymd-His').'-'.wp_generate_password(5,false,false).'.zip';$file=trailingslashit($root).$name;$z=new ZipArchive();if($z->open($file,ZipArchive::CREATE)!==true)return new WP_Error('backup','Cannot create backup.');foreach($this->files($dir) as $f)$z->addFile($dir.'/'.$f,$f);$z->close();return $file;}
 private function rm($d){if(!file_exists($d))return;if(is_file($d)||is_link($d)){@unlink($d);return;}$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $f){if($f->isDir()&&!$f->isLink())@rmdir($f->getPathname());else @unlink($f->getPathname());}@rmdir($d);}
 private function deploy_repo($type,$slug){
  $s=$this->s();$target=$this->target($type,$slug);if(is_wp_error($target))return $target;$parent=dirname($target);if(!is_writable($parent))return new WP_Error('write','Destination is not writable.');
  if(!class_exists('ZipArchive'))return new WP_Error('zip','PHP ZipArchive is required for backup and rollback.');
  $url='https://api.github.com'.$this->rp().'/zipball/'.rawurlencode($s['branch']);$r=wp_remote_get($url,['timeout'=>90,'redirection'=>5,'headers'=>['Authorization'=>'Bearer '.$this->token(),'Accept'=>'application/vnd.github+json','User-Agent'=>'WP-GitHub-Connect']]);if(is_wp_error($r))return $r;$body=wp_remote_retrieve_body($r);if(wp_remote_retrieve_response_code($r)!==200||strlen($body)>self::MAX_ZIP)return new WP_Error('archive','GitHub ZIP download failed or is larger than 50 MB.');
  require_once ABSPATH.'wp-admin/includes/file.php';
  global $wp_filesystem;
  if (!WP_Filesystem() || !is_object($wp_filesystem)) { return new WP_Error('fs_unavailable','Could not initialize the WordPress filesystem for deployment.'); }
  $zip=wp_tempnam('wpgc.zip');file_put_contents($zip,$body);$work=trailingslashit(get_temp_dir()).'wpgc-'.wp_generate_password(10,false,false);wp_mkdir_p($work);$u=unzip_file($zip,$work);@unlink($zip);if(is_wp_error($u)){$this->rm($work);return $u;}
  $roots=glob($work.'/*',GLOB_ONLYDIR);if(!$roots||count($roots)!==1){$this->rm($work);return new WP_Error('archive','Unexpected GitHub archive layout.');}$src=$roots[0];
  if($type==='plugin'){
   $valid=false;
   $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src,FilesystemIterator::SKIP_DOTS));
   foreach($it as $candidate){
    if(!$candidate->isFile()||strtolower($candidate->getExtension())!=='php')continue;
    $header=file_get_contents($candidate->getPathname(),false,null,0,8192);
    if($header!==false&&stripos($header,'Plugin Name:')!==false){$src=dirname($candidate->getPathname());$valid=true;break;}
   }
   if(!$valid){$this->rm($work);return new WP_Error('plugin','Plugin Name header not found in the downloaded repository archive.');}
  }
  else {if(!is_file($src.'/style.css')||!preg_match('/^[ \t\/*#@]*Theme Name\s*:/mi',file_get_contents($src.'/style.css',false,null,0,8192))){$this->rm($work);return new WP_Error('theme','Theme Name header not found in root style.css.');}}
  $b=$this->backup($target);if(is_wp_error($b)){$this->rm($work);return $b;}$stage=$target.'.wpgc-stage';if(!copy_dir($src,$stage)){$this->rm($stage);$this->rm($work);return new WP_Error('copy','Could not stage files.');}
  $old=$target.'.wpgc-old';if(file_exists($target)&&!@rename($target,$old)){$this->rm($stage);$this->rm($work);return new WP_Error('swap','Could not move existing destination.');}
  if(!@rename($stage,$target)){if(file_exists($old))@rename($old,$target);$this->rm($stage);$this->rm($work);return new WP_Error('swap','Deploy failed; old version restored.');}
  $this->rm($old);$this->rm($work);$hist=(array)get_option('wpgc_history',[]);array_unshift($hist,['backup'=>$b,'target'=>$target,'type'=>$type,'slug'=>$slug,'repo'=>$s['repo'],'branch'=>$s['branch'],'time'=>time()]);update_option('wpgc_history',array_slice($hist,0,10),false);$this->patch(['last_deploy'=>current_time('mysql')]);return true;
 }
 public function remote_deploy($type,$slug){ return $this->deploy_repo(sanitize_key($type),sanitize_text_field($slug)); }
 function deploy(){$this->verify('deploy');$type=sanitize_key(wp_unslash($_POST['type']??''));$slug=sanitize_title(wp_unslash($_POST['slug']??''));$r=$this->deploy_repo($type,$slug);if(is_wp_error($r))wp_die(esc_html($r->get_error_message()));wp_safe_redirect($this->url(['deployed'=>1]));exit;}
 function rollback(){
  $this->verify('rollback');$i=absint($_POST['i']??99);$h=(array)get_option('wpgc_history',[]);if(!isset($h[$i]))wp_die('Backup not found.');$e=$h[$i];$base=$e['type']==='plugin'?WP_PLUGIN_DIR:get_theme_root();if(strpos($e['target'],trailingslashit(realpath($base)))!==0||!is_file($e['backup']))wp_die('Invalid backup target.');
  $work=trailingslashit(get_temp_dir()).'wpgc-restore-'.wp_generate_password(8,false,false);wp_mkdir_p($work);$z=new ZipArchive();if($z->open($e['backup'])!==true||!$z->extractTo($work))wp_die('Could not extract backup.');require_once ABSPATH.'wp-admin/includes/file.php';$stage=$e['target'].'.wpgc-restore';if(!copy_dir($work,$stage))wp_die('Could not stage backup.');$old=$e['target'].'.wpgc-before-rollback';if(file_exists($e['target']))@rename($e['target'],$old);if(!@rename($stage,$e['target'])){if(file_exists($old))@rename($old,$e['target']);wp_die('Rollback failed.');}$this->rm($old);$this->rm($work);wp_safe_redirect($this->url(['rolledback'=>1]));exit;
 }
 function page(){
  $this->ok();if(isset($_GET['repo'])){$selected=sanitize_text_field(wp_unslash($_GET['repo']));if(preg_match('~^[\w.-]+/[\w.-]+$~',$selected))$this->patch(['repo'=>$selected]);}if(isset($_GET['branch'])){$selected_branch=sanitize_text_field(wp_unslash($_GET['branch']));if($selected_branch!=='')$this->patch(['branch'=>$selected_branch]);}$s=$this->s();echo '<div class="wrap wpgc-shell"><div class="wpgc-hero"><h1>WP GitHub Connect <span style="font-size:12px;opacity:.7">v1.4.0</span></h1><p>Your WordPress workspace, connected to GitHub. Manage code, commit changes and deploy with confidence.</p></div>';
  foreach(['saved'=>'Settings saved.','connected'=>'GitHub connected.','disconnected'=>'GitHub disconnected.','updated'=>'File committed.','created'=>'File created.','deleted'=>'File deleted.','deployed'=>'Deployment completed.','rolledback'=>'Backup restored.'] as $k=>$v)if(isset($_GET[$k]))$this->msg($v);
  echo '<section class="wpgc-card"><h2>1. GitHub connection</h2><p class="wpgc-muted">Register a GitHub OAuth App. Use this callback URL in your OAuth App settings:</p><code>'.esc_html($this->callback()).'</code>';
  $this->form('save_settings');echo '<table class="form-table"><tr><th>OAuth Client ID</th><td><input class="regular-text" name="client_id" value="'.esc_attr($s['client_id']).'"></td></tr><tr><th>OAuth Client Secret</th><td><input class="regular-text" type="password" name="client_secret" placeholder="'.($s['client_secret']?'Saved; enter to replace':'Client Secret').'"></td></tr><tr><th>Repository</th><td><input class="regular-text" name="repo" value="'.esc_attr($s['repo']).'" placeholder="owner/repository"></td></tr><tr><th>Branch</th><td><input class="regular-text" name="branch" value="'.esc_attr($s['branch']).'"></td></tr></table>';submit_button('Save settings');echo '</form></section>';
  if(!$this->token()){$authorize_link=wp_nonce_url($this->url(['wpgc_start_oauth'=>1]),'wpgc_start_oauth');echo '<section class="wpgc-card"><h2>Connection status</h2><p class="wpgc-muted">Your GitHub account is not connected. First save the OAuth Client ID and Client Secret, then click “Authorize GitHub” below.</p><p><a class="button button-primary" href="'.esc_url($authorize_link).'">Authorize GitHub</a></p><p class="description">This uses a direct, nonce-protected navigation instead of a form submission.</p></section></div>';return;}
  $user=$this->api('GET','/user');if(is_wp_error($user)){$this->msg('A token is saved, but GitHub could not verify the connection: '.$user->get_error_message(),'error');echo '<section class="wpgc-card"><strong>Connection needs attention</strong><p>Reconnect to GitHub to restore access.</p>';$this->form('connect');submit_button('Reconnect to GitHub','primary');echo '</form></section>'; }else{echo '<section class="wpgc-status"><img class="wpgc-avatar" src="'.esc_url($user['avatar_url']??''). '" alt=""><div class="wpgc-status-main"><div class="wpgc-status-title"><span class="wpgc-live"></span>Connected to GitHub</div><div class="wpgc-status-sub">Signed in as <strong>@'.esc_html($user['login']).'</strong>'.(!empty($user['name'])?' · '.esc_html($user['name']):'').'</div></div><span class="wpgc-pill">● Active</span></section>';$this->form('disconnect');submit_button('Disconnect account','secondary');echo '</form>';}
  $repos=$this->api_all('/user/repos?sort=updated&affiliation=owner,collaborator,organization_member');
  if(is_wp_error($repos))$this->msg($repos->get_error_message(),'error');else{
   echo '<section class="wpgc-card"><h2>2. Repository workspace</h2><p class="wpgc-muted">All repositories your authorized GitHub account can access are listed here, including private repositories when the OAuth app has the <code>repo</code> permission.</p><form method="get"><input type="hidden" name="page" value="'.self::PAGE.'"><select name="repo" required><option value="">Select a repository</option>';
   foreach($repos as $r)echo '<option value="'.esc_attr($r['full_name']).'"'.selected($s['repo'],$r['full_name'],false).'>'.esc_html($r['full_name'].(!empty($r['private'])?' (private)':'')).'</option>';
   echo '</select> Branch ';
   $branches=$s['repo']?$this->api_all($this->rp().'/branches'): [];
   if(is_wp_error($branches)){$this->msg($branches->get_error_message(),'error');echo '<input name="branch" value="'.esc_attr($s['branch']).'" size="18">';}
   elseif($branches){echo '<select name="branch">';foreach($branches as $b)echo '<option value="'.esc_attr($b['name']).'"'.selected($s['branch'],$b['name'],false).'>'.esc_html($b['name']).'</option>';echo '</select>';}
   else echo '<input name="branch" value="'.esc_attr($s['branch']).'" size="18" placeholder="main">';
   echo ' Folder <input name="path" value="'.esc_attr(sanitize_text_field(wp_unslash($_GET['path']??''))).'" placeholder="root">';submit_button('Open repository','primary','submit',false);echo '</form>';}
  $repo=$s['repo'];$folder=sanitize_text_field(wp_unslash($_GET['path']??''));if($repo&&($rp=$this->rp())){$list=$this->api('GET',$rp.'/contents'.($folder?'/'.$this->ep($folder):'').'?ref='.rawurlencode($s['branch']));if(is_wp_error($list))$this->msg($list->get_error_message(),'error');elseif(is_array($list)){echo '<table class="widefat striped"><tr><th>File / Folder</th><th>Action</th></tr>';foreach($list as $x){echo '<tr><td>'.esc_html($x['name']).'</td><td>'.($x['type']==='dir'?'<a href="'.esc_url($this->url(['path'=>$x['path']])).'">Open</a>':'<a href="'.esc_url($this->url(['edit'=>$x['path']])).'">Read / Edit</a>').'</td></tr>';}echo '</table>';}
   $edit=$this->path(wp_unslash($_GET['edit']??''));if($edit&&!is_wp_error($edit)){$f=$this->api('GET',$rp.'/contents/'.$this->ep($edit).'?ref='.rawurlencode($s['branch']));if(!is_wp_error($f)&&isset($f['content'],$f['sha'])){$c=base64_decode(preg_replace('/\s+/','',$f['content']),true);if($c!==false&&strlen($c)<=self::MAX_FILE){echo '<h3>'.esc_html($edit).'</h3>';$this->form('save_file');echo '<input type="hidden" name="path" value="'.esc_attr($edit).'"><input type="hidden" name="sha" value="'.esc_attr($f['sha']).'"><textarea name="content" style="width:100%;min-height:350px;font:13px monospace">'.esc_textarea($c).'</textarea>';submit_button('Commit changes');echo '</form>';$this->form('delete_file');echo '<input type="hidden" name="path" value="'.esc_attr($edit).'"><input type="hidden" name="sha" value="'.esc_attr($f['sha']).'">';submit_button('Delete file','delete');echo '</form>';}}}
   echo '<h3>Create file</h3>';$this->form('create_file');echo '<input class="regular-text" name="new_path" placeholder="folder/new-file.txt" required><textarea name="content" style="width:100%;min-height:90px"></textarea>';submit_button('Create and commit');echo '</form>';
  }
  echo '</section><section class="wpgc-card"><h2>3. Deploy to this WordPress site</h2><p class="wpgc-muted">Deploy the selected branch as a plugin or theme. The current destination is backed up first.</p>';$this->form('deploy');echo '<select name="type"><option value="plugin">Plugin</option><option value="theme">Theme</option></select> Destination folder <input name="slug" required pattern="[A-Za-z0-9._-]+" placeholder="my-plugin">';submit_button('Backup and Deploy','primary');echo '</form>';
  if($s['last_deploy'])echo '<p>Last deployment: '.esc_html($s['last_deploy']).'</p>';$h=(array)get_option('wpgc_history',[]);if($h){echo '<h3>Backups / Rollback</h3><table class="widefat striped">';foreach($h as $i=>$e){echo '<tr><td>'.esc_html($e['type'].': '.$e['slug']).'</td><td>'.esc_html($e['repo'].' / '.$e['branch']).'</td><td>'.esc_html(wp_date('Y-m-d H:i',$e['time'])).'</td><td>';$this->form('rollback');echo '<input type="hidden" name="i" value="'.(int)$i.'">';submit_button('Rollback','secondary','submit',false,['onclick'=>"return confirm('Restore this backup?')"]);echo '</form></td></tr>';}echo '</table>';}
  echo '</section><p class="description">Admin-only controls. Tokens are encrypted with WordPress salts. Deploy requires PHP ZipArchive and writable plugin/theme directories. Use staging first; database migrations and build pipelines are not included.</p></div>';
 }
}
$GLOBALS['wpgc_v1_instance'] = new WPGC_V1();

// Authenticated remote management API (WordPress REST API + Application Passwords).
require_once plugin_dir_path(__FILE__) . 'includes/class-wpgc-remote-api.php';
WPGC_Remote_API::boot();

// Stateless MCP endpoint for ChatGPT-compatible MCP clients.
require_once plugin_dir_path(__FILE__) . 'includes/class-wpgc-mcp.php';
WPGC_MCP::boot();
