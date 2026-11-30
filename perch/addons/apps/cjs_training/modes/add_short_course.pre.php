<?php

	  $SCourses = new CJS_Training_Short_Courses($API);
    $Organisations = new CJS_Training_Organisations($API);
    $CJSOrganisations = new CJS_Organisations_Orgs($API);

    $HTML     = $API->get('HTML');
    $Form     = $API->get('Form');
    $Text     = $API->get('Text');
    $Template = $API->get ('Template');
    
    function switchDate($input){
      $dates = explode("-",$input);
      return "$dates[2]-$dates[1]-$dates[0]";
    }


    // THIS IS THE MASTER FORM TEMPLATE FOR THIS ITEM - THE FIRST BIT IS THE PATH, THE SECOND IS THE 'NAMESPACE'
    $Template->set('cjs_training/short_courses.html','cjs');

    // SETTING SOME VARIABLES
    $result = false;
    $message = false;

    // DO WE HAVE AN ID? IF SO, IT'S AN 'EDIT'...
    if (isset($_GET['id']) && $_GET['id']!='') {
    	  // GET THE ITEM AND MAKE IT INTO AN ARRAY
        $shortID = (int) $_GET['id'];    
        $SCourse = $SCourses->find($shortID, true);
        $details = $SCourse->to_array();
        
        // SET THE HEADING
        $heading1 = 'Edit Short Course';
      
        $buttonText = 'Update Short Course';
        
    }else{
      	// NO - WE'RE MAKING A NEW ONE
        $SCourse = false;
        $shortID = false;
        $details = array();
        
        // SET THE HEADING
        $heading1 = 'Add Short Course';
      
        // SET THE FORM BUTTON TEXT
        $buttonText = 'Add Short Course';
      
    }
    
    // HANDLE BLOCKS FROM TEMPLATE
    $Form->handle_empty_block_generation($Template);

    // SET REQUIRED FIELDS
    $Form->set_required_fields_from_template($Template, $details);

    if($Form->submitted()) {
        //FOR ITEMS PROGRAMMATICALLY ADDED TO FORM
        $postvars =  array('startDate', 'startText', 'shortTitle', 'categoryOne', 'categoryTwo', 'categoryThree',
                                'numberDays','location', 'lat', 'lng', 'webinar', 'online', 'county', 'provider', 'advertTelephone', 'advertEmail', 'advertWebsite', 'advertWebsiteShort',
                                'ticketingURL', 'advertLink', 'freeCourse', 'logo', 'logoAlt', 'displayAd', 'tOrganisationID', 'organisationName',
                                'contactName', 'contactTelephone', 'contactEmail' ,'firstOnline', 'checkDate', 'displayUntil', 
                                'advertType', 'advertPaid', 'advertCost', 'freeAd', 'courseCost', 'concessionsAvailable', 'advertStatus');	
    	  $data = $Form->receive($postvars);
        /* Stamp dateUpdated on every save. The column has always existed on
           this table but there is no field for it in this form, so it was
           never written and sat at 0% populated - which left the advert-check
           grace rule ("skip anything posted or updated recently") with only
           firstOnline to work from. Set here rather than added to the form
           because nobody should have to remember to type today's date.
           Back-dating, where it is ever needed, is a job for the database. */
        $data['dateUpdated'] = date('Y-m-d');


        //GETS PROPER DATE STRUCTURE FOR DATE FIELDS
        $data['startDate'] = switchDate($data['startDate']);
      	$data['firstOnline'] = switchDate($data['firstOnline']);
        $data['checkDate'] = switchDate($data['checkDate']);
        $data['displayUntil'] = switchDate($data['displayUntil']);
        
        $data['organisationID'] = $data['tOrganisationID'];
        unset($data['tOrganisationID']);
        
        if(!isset($data['freeCourse'])){$data['freeCourse']  = '0';}
        if(!isset($data['concessionsAvailable'])){$data['concessionsAvailable']  = '0';}
        if(!isset($data['freeAd'])){$data['freeAd']  = '0';}
        if(!isset($data['displayAd'])){$data['displayAd']  = '0';}
        
        if(!isset($data['webinar'])){$data['webinar']  = '0';}
        if(!isset($data['online'])){$data['online']  = '0';}
      
        // READ IN DYNAMIC FIELDS FROM TEMPLATE
        $previous_values = false;
        if (isset($details['shortDynamicFields'])) {
            $previous_values = PerchUtil::json_safe_decode($details['shortDynamicFields'], true);
        }
        
        $apiv4 = 'https://api-ssl.bitly.com/v4/bitlinks';
        $genericAccessToken = (defined('CJS_BITLY_TOKEN') ? CJS_BITLY_TOKEN : '');
        
        $bitlyPayload = array('long_url' => $data['advertWebsite']); // renamed
        $payload = json_encode($bitlyPayload);
        
        $header = array(
            'Authorization: Bearer ' . $genericAccessToken,
            'Content-Type: application/json',
            'Content-Length: ' . strlen($payload)
        );
        
        $ch = curl_init($apiv4);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "POST");
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $header);
        $result = curl_exec($ch);
        
        $result = json_decode($result,true);
        $data['advertWebsiteShort'] = $result['link'] ?? $data['advertWebsite']; // fall back to original URL if Bitly fails
        
        // // Generated by curl-to-PHP: http://incarnate.github.io/curl-to-php/
		// $ch = curl_init();
		// 
		// curl_setopt($ch, CURLOPT_URL, 'https://api-ssl.bitly.com/v4/shorten');
		// curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
		// curl_setopt($ch, CURLOPT_POST, 1);
		// curl_setopt($ch, CURLOPT_POSTFIELDS, "{\n  \"long_url\": \"".$data['advertWebsite']."\",\n  \"domain\": \"c-js.info\"\n}");
		// 
		// $headers = array();
		// $headers[] = 'Authorization: Bearer 92055b23087a5945a7085303394a6b8bf34a4630';
		// $headers[] = 'Content-Type: application/json';
		// curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
		// 
		// $result = curl_exec($ch);
		// if (curl_errno($ch)) {
		//     echo 'Error:' . curl_error($ch);
		// }
		// curl_close($ch);
		// 
		// $urlData = json_decode($result,true);
		// $data['advertWebsiteShort'] = $urlData['link'];
      
//         $url = trim($data['advertWebsite']);	
//         $bitly = 'http://api.bit.ly/shorten?version=2.0.1&longUrl='.urlencode($url).'&login=cjstraining&apiKey=R_641123f2e44e4482aca77288259bfb60&format=json';
//         $response = file_get_contents($bitly);
//         $json = @json_decode($response,true);
//         $shortURL = $json['results'][$url]['shortUrl'];
//         $data['advertWebsiteShort'] = $shortURL;
      
        // GET DYNAMIC FIELDS AND CREATE JSON ARRAY FOR DB
        $dynamic_fields = $Form->receive_from_template_fields($Template, $previous_values, $SCourses, $SCourse);

      
        $data['shortDynamicFields'] = PerchUtil::json_safe_encode($dynamic_fields);
      
        // IF WE HAVE AN ORG UPDATE IT
        if (is_object($SCourse)) {
            $result = $SCourse->update($data);
        }else{
            // OTHERWISE CREATE IT
            if (isset($data['shortID'])) unset($data['shortID']);

            $new_scourse = $SCourses->create($data);

            // SHOW RELEVANT MESSAGE
            if ($new_scourse) {
                PerchUtil::redirect($API->app_path() .'/short_courses/add_new/?id='.$new_scourse->id().'&created=1');
            }else{
                $message = $HTML->failure_message('Sorry, that short course could not be updated.');
            }
        }
    	
        // SHOW RELEVANT MESSAGE
        if ($result) {
            $message = $HTML->success_message('Your short course has been successfully updated. Return to %sShort Courses%s', '<a href="'.$API->app_path() .'/short_courses/">', '</a>');  
        }else{
            $message = $HTML->failure_message('Sorry, that short course could not be updated.');
        }
        
        // GET ORG DATA TO POPULATE FORM
        if (is_object($SCourse)) {
            $details = $SCourse->to_array();
        }else{
            $details = array();
        }
        
    }
    
    if (isset($_GET['created']) && !$message) {
        $message = $HTML->success_message('Your short course has been successfully created. Return to %sShort Courses%s', '<a href="'.$API->app_path() .'/short_courses/">', '</a>'); 
    }