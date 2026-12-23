<?php 
/**
 * Audit_log Page Controller
 * @category  Controller
 */
class Audit_logController extends SecureController{
	function __construct(){
		parent::__construct();
		$this->tablename = "audit_log";
	}
	/**
     * List page records
     * @param $fieldname (filter record by a field) 
     * @param $fieldvalue (filter field value)
     * @return BaseView
     */
	function index($fieldname = null , $fieldvalue = null){
		$request = $this->request;
		$db = $this->GetModel();
		$tablename = $this->tablename;
		//"UserID" nyimpen id_user numerik doang -- gak kebaca manusia di list
		//(cuma keliatan "1", "13", dst). Join ke users buat ikut nampilin
		//username di kolom yang sama, TANPA ubah apa yang disimpen di UserID.
		$fields = array(
			"audit_log.log_id",
			'audit_log."Timestamp"',
			'audit_log."Action"',
			'audit_log."TableName"',
			'audit_log."UserID"',
			'audit_log."ServerIP"',
			'audit_log."RequestURL"',
			'audit_log."RequestData"',
			'audit_log."RequestMsg"',
			'users.username AS user_username',
			'users.nama AS user_nama',
			'users.area AS user_area'
		);
		$db->join('users', 'CAST(users.id_user AS VARCHAR) = audit_log."UserID"', 'LEFT');
		$pagination = $this->get_pagination(MAX_RECORD_COUNT); // get current pagination e.g array(page_number, page_limit)
		//search table record
		if(!empty($request->search)){
			$text = trim($request->search);
			// Kolom audit_log huruf besar (peninggalan MySQL yang gak peduli besar-kecil huruf kolom) --
			// wajib di-quote di Postgres, kalau enggak otomatis di-lowercase-in dan gagal match kolom asli.
			// audit_log."UserID" nyimpen id_user NUMERIK (dipakai fitur "lihat
			// detail user" -- tombol mata di kolom UserID nge-link ke
			// users/view/$UserID, butuh id_user asli, bukan username). Jadi search
			// biasa (LIKE ke UserID) gak bakal pernah ketemu kalau orang ngetik
			// NAMA/NIK user (misal "superadmin") -- ditemukan lewat laporan user.
			// Fix-nya nambah EXISTS ke tabel users biar bisa dicari by
			// username/nama juga, TANPA ubah apa yang disimpen di UserID (biar
			// tombol lihat detail user tetap jalan).
			$search_condition = '(
				CAST(audit_log.log_id AS VARCHAR) ILIKE ? OR
				audit_log."Timestamp" ILIKE ? OR
				audit_log.id_log ILIKE ? OR
				audit_log."Action" ILIKE ? OR
				audit_log."TableName" ILIKE ? OR
				audit_log."UserID" ILIKE ? OR
				audit_log."SQLQuery" ILIKE ? OR
				audit_log."ServerIP" ILIKE ? OR
				audit_log."RequestURL" ILIKE ? OR
				audit_log."RequestData" ILIKE ? OR
				audit_log."RequestCompleted" ILIKE ? OR
				audit_log."RequestMsg" ILIKE ? OR
				EXISTS (
					SELECT 1 FROM "users" u
					WHERE CAST(u.id_user AS VARCHAR) = audit_log."UserID"
					AND (u.username ILIKE ? OR u.nama ILIKE ?)
				)
			)';
			$search_params = array(
				"%$text%","%$text%","%$text%","%$text%","%$text%","%$text%","%$text%","%$text%","%$text%","%$text%","%$text%","%$text%","%$text%","%$text%"
			);
			//setting search conditions
			$db->where($search_condition, $search_params);
			 //template to use when ajax search
			$this->view->search_template = "audit_log/search.php";
		}
		if(!empty($request->action_filter)){
			$db->where('audit_log."Action"', trim($request->action_filter));
		}
		if(!empty($request->table_filter)){
			$db->where('audit_log."TableName"', trim($request->table_filter));
		}
		if(!empty($request->date_from)){
			$db->where('audit_log."Timestamp"', trim($request->date_from) . " 00:00:00", ">=");
		}
		if(!empty($request->date_to)){
			$db->where('audit_log."Timestamp"', trim($request->date_to) . " 23:59:59", "<=");
		}
		if(!empty($request->orderby)){
			$orderby = $request->orderby;
			$ordertype = (!empty($request->ordertype) ? $request->ordertype : ORDER_TYPE);
			$db->orderBy($orderby, $ordertype);
		}
		else{
			$db->orderBy("audit_log.log_id", ORDER_TYPE);
		}
		if($fieldname){
			$filters = array('log_id' => 'audit_log.log_id', 'Action' => 'audit_log."Action"', 'TableName' => 'audit_log."TableName"', 'UserID' => 'audit_log."UserID"');
			if (!array_key_exists($fieldname, $filters)) { http_response_code(404); return $this->render_view('errors/notfound.php', null, 'info_layout.php'); }
			$db->where($filters[$fieldname], $fieldvalue);
		}
		$tc = $db->withTotalCount();
		$records = array_map(array($this, 'redactForViewer'), $db->get($tablename, $pagination, $fields) ?: array());
		$records_count = count($records);
		$total_records = intval($tc->totalCount);
		$page_limit = $pagination[1];
		$total_pages = ceil($total_records / $page_limit);
		$data = new stdClass;
		$data->records = $records;
		$data->record_count = $records_count;
		$data->total_records = $total_records;
		$data->total_page = $total_pages;
		$table_rows = $db->rawQuery('SELECT DISTINCT "TableName" FROM audit_log WHERE "TableName" IS NOT NULL AND "TableName" <> \'\' ORDER BY "TableName"');
		$data->table_options = array_column($table_rows, 'TableName');
		if($db->getLastError()){
			$this->set_page_error();
		}
		$page_title = $this->view->page_title = "Audit Log";
		$this->view->report_filename = date('Y-m-d') . '-' . $page_title;
		$this->view->report_title = $page_title;
		$this->view->report_layout = "report_layout.php";
		$this->view->report_paper_size = "A4";
		$this->view->report_orientation = "portrait";
		$this->render_view("audit_log/list.php", $data); //render the full page
	}
	/**
	 * Log menyimpan data request mentah, termasuk hash password saat akun dibuat/diubah.
	 * Selain Administrator, nilai rahasia itu tidak ikut ditampilkan maupun diekspor.
	 */
	private function redactForViewer($record){
		if(intval(get_active_user('user_role_id')) === 1){ return $record; }
		if(isset($record['SQLQuery']) && preg_match('/password|reset_key/i', $record['SQLQuery'])){
			$record['SQLQuery'] = '[disembunyikan: memuat data rahasia akun]';
		}
		if(isset($record['RequestData']) && preg_match('/password|reset_key/i', $record['RequestData'])){
			$request_data = json_decode($record['RequestData'], true);
			if(is_array($request_data)){
				array_walk_recursive($request_data, function(&$value, $key){
					if(preg_match('/password|reset_key/i', (string)$key)){ $value = '[disembunyikan]'; }
				});
				$record['RequestData'] = json_encode($request_data);
			}
			else{
				$record['RequestData'] = '[disembunyikan: memuat data rahasia akun]';
			}
		}
		return $record;
	}
	/**
     * View record detail 
	 * @param $rec_id (select record by table primary key) 
     * @param $value value (select record by value of field name(rec_id))
     * @return BaseView
     */
	function view($rec_id = null, $value = null){
		$request = $this->request;
		$db = $this->GetModel();
		$rec_id = $this->rec_id = urldecode($rec_id);
		$tablename = $this->tablename;
		$fields = array("log_id",
			'"Timestamp"',
			"id_log",
			'"Action"',
			'"TableName"',
			'"UserID"',
			'users.username AS user_username',
			'"SQLQuery"',
			'"ServerIP"',
			'"RequestURL"',
			'"RequestData"',
			'"RequestCompleted"',
			'"RequestMsg"');
		$db->join('users', 'CAST(users.id_user AS VARCHAR) = audit_log."UserID"', 'LEFT');
		if($value){
			$db->where($rec_id, urldecode($value)); //select record based on field name
		}
		else{
			$db->where("audit_log.log_id", $rec_id); //select record based on primary key
		}
		$record = $db->getOne($tablename, $fields );
		if($record){
			$record = $this->redactForViewer($record);
			$page_title = $this->view->page_title = "View  Audit Log";
		$this->view->report_filename = date('Y-m-d') . '-' . $page_title;
		$this->view->report_title = $page_title;
		$this->view->report_layout = "report_layout.php";
		$this->view->report_paper_size = "A4";
		$this->view->report_orientation = "portrait";
		}
		else{
			if($db->getLastError()){
				$this->set_page_error();
			}
			else{
				$this->set_page_error("No record found");
			}
		}
		return $this->render_view("audit_log/view.php", $record);
	}
}
