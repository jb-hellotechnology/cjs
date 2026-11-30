<?php

	  $Providers = new CJS_Training_Providers($API);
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
    $Template->set('cjs_training/provider.html','cjs');

    // SETTING SOME VARIABLES
    $result = false;
    $message = false;

    // DO WE HAVE AN ID? IF SO, IT'S AN 'EDIT'...
    if (isset($_GET['id']) && $_GET['id']!='') {
    	  // GET THE ITEM AND MAKE IT INTO AN ARRAY
        $providerID = (int) $_GET['id'];    
        $Provider = $Providers->find($providerID, true);
        $details = $Provider->to_array();
        
        // SET THE HEADING
        $heading1 = 'Edit Provider';
      
        $buttonText = 'Update Provider';
        
    }else{
      	// NO - WE'RE MAKING A NEW ONE
        $Provider = false;
        $providerID = false;
        $details = array();
        
        // SET THE HEADING
        $heading1 = 'Add Provider';
      
        // SET THE FORM BUTTON TEXT
        $buttonText = 'Add Provider';
      
    }
    
    // HANDLE BLOCKS FROM TEMPLATE
    $Form->handle_empty_block_generation($Template);

    // SET REQUIRED FIELDS
    $Form->set_required_fields_from_template($Template, $details);

    if($Form->submitted()) {
        //FOR ITEMS PROGRAMMATICALLY ADDED TO FORM
        $postvars = array('providerName', 'description', 'advertTelephone', 'advertEmail', 'advertWebsite', 'advertWebsiteShort', 'advertLink',
                               'logo', 'logoAlt', 'displayAd', 'location', 'county', 'cShort', 'cHnd', 'cDiploma', 'cNvq', 'cHnc', 'cMsc', 
                               'cDegree', 'cBtec', 'cFoundation', 'cPhd', 'cApprenticeship', 'tOrganisationID', 'organisationName',
                               'contactName', 'contactTelephone', 'contactEmail' ,'firstOnline', 'checkDate', 'displayUntil', 'advertType', 
                               'advertPaid', 'advertCost', 'notes', 'freeAd', 'advertStatus');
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
      	$data['firstOnline'] = switchDate($data['firstOnline']);
        $data['checkDate'] = switchDate($data['checkDate']);

        if($data['displayUntil']==''){
	    	$data['displayUntil']=='0000-00-00';
	    }else{
			$data['displayUntil'] = switchDate($data['displayUntil']);
        }
        
        $data['organisationID'] = $data['tOrganisationID'];
        unset($data['tOrganisationID']);
        
        if(!isset($data['cShort'])){$data['cShort']  = '0';}
        if(!isset($data['cHnd'])){$data['cHnd']  = '0';}
        if(!isset($data['cDiploma'])){$data['cDiploma']  = '0';}
        if(!isset($data['cNvq'])){$data['cNvq']  = '0';}
        if(!isset($data['cHnc'])){$data['cHnc']  = '0';}
        if(!isset($data['cMsc'])){$data['cMsc']  = '0';}
        if(!isset($data['cDegree'])){$data['cDegree']  = '0';}
        if(!isset($data['cBtec'])){$data['cBtec']  = '0';}
        if(!isset($data['cFoundation'])){$data['cFoundation']  = '0';}
        if(!isset($data['cPhd'])){$data['cPhd']  = '0';}
        if(!isset($data['cApprenticeship'])){$data['cApprenticeship']  = '0';}
        
        if(!isset($data['advertPaid'])){$data['advertPaid']  = '0';}
        if(!isset($data['freeAd'])){$data['freeAd']  = '0';}
      
        // READ IN DYNAMIC FIELDS FROM TEMPLATE
        $previous_values = false;
        if (isset($details['providerDynamicFields'])) {
            $previous_values = PerchUtil::json_safe_decode($details['providerDynamicFields'], true);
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
      
        # GENERATE BIT.LY URL
        // Generated by curl-to-PHP: http://incarnate.github.io/curl-to-php/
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
		// $data['advertWebsiteShort'] = '';
		// $data['advertWebsiteShort'] = $urlData['link'];
        
        // GET DYNAMIC FIELDS AND CREATE JSON ARRAY FOR DB
        $dynamic_fields = $Form->receive_from_template_fields($Template, $previous_values, $Providers, $Provider);
//        $dynamic_fields['shortURL'] = $shortURL;
      
        $data['providerDynamicFields'] = PerchUtil::json_safe_encode($dynamic_fields);
      
        // IF WE HAVE AN ORG UPDATE IT
        if (is_object($Provider)) {
            $result = $Provider->update($data);
        }else{
            // OTHERWISE CREATE IT
            if (isset($data['providerID'])) unset($data['providerID']);

            $new_provider = $Providers->create($data);

            // SHOW RELEVANT MESSAGE
            if ($new_provider) {
                PerchUtil::redirect($API->app_path() .'/providers/add_new/?id='.$new_provider->id().'&created=1');
            }else{
                $message = $HTML->failure_message('Sorry, that Provider could not be updated.');
            }
        }
    	
        // SHOW RELEVANT MESSAGE
        if ($result) {
            $message = $HTML->success_message('Your Provider has been successfully updated. Return to %sProviders%s', '<a href="'.$API->app_path() .'/providers/">', '</a>');  
        }else{
            $message = $HTML->failure_message('Sorry, that Provider could not be updated.');
        }
        
        // GET ORG DATA TO POPULATE FORM
        if (is_object($Provider)) {
            $details = $Provider->to_array();
        }else{
            $details = array();
        }
        
    }
    
    if (isset($_GET['created']) && !$message) {
        $message = $HTML->success_message('Your Provider has been successfully created. Return to %sProviders%s', '<a href="'.$API->app_path() .'/providers/">', '</a>'); 
    }