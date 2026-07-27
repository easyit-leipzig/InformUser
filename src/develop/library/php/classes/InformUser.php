<?php
function mailGmail( $fromUser, $fromName, $toUser, $toName, $subject, $title, $contentEmail, $isIntern, $attachments = [] ) {
    require_once __DIR__ . "/PHPMailer/Exception.php";
    require_once __DIR__ . "/PHPMailer/PHPMailer.php";
    $mail = new \PHPMailer\PHPMailer\PHPMailer();
    $mail -> CharSet = "UTF-8";
    $mail -> setFrom( $fromUser, $fromName );
    $mail -> addAddress( $toUser, $toName );
    $mail -> isHtml(true);
    $mail -> AddEmbeddedImage(__DIR__ . '/../images/logo.png', 'TBP', 'logo.png');
    foreach( $attachments as $attachment ) {
        if( isset( $attachment["path"] ) && is_file( $attachment["path"] ) ) {
            $mail -> addAttachment( $attachment["path"], $attachment["name"] ?? basename( $attachment["path"] ) );
        }
    }

    $mail -> Subject = $subject;
    
                $content = '<html>
                                    <body>
                                    <head>
                                        <title>Informations-E-Mail der Domain "Suchtselbsthilfe-Regenbogen"</title>
                                    </head>
                                        <img src="cid:TBP" alt="Logo" style="width: 150px">
                                        <h4>' . $title . '</h4>
                                        <h3>Hinweis</h3>
                                        ';
                                        if(  $isIntern ) {
                                            $content .= '<p>Dies ist eine automatisch erzeugte E-Mail. Bitte antworte nicht darauf.</p>';
                                        } else {
                                            $content .= '<p>Dies ist eine automatisch erzeugte E-Mail. Bitte antworten Sie nicht darauf.</p>';
                                        }
                                        $content .= '<h3>Inahlt</h3>
                        ' . $contentEmail . '
                                            <p>&nbsp;</p>
                                            ';
                                            if( $isIntern ) {
                                                $content .= '    
                                            <p>Dein "Suchtselbsthilfe-Regenbogen"-Team</p>
                                            <address>
                                                <dl>
                                                    <dt>E-Mail: ' . $fromUser . '</dt>
                                                    <dt>Telefon: +49 341 444 232 2</dt>
                                                    <dt>Adresse:</dt><dd>Demmeringstraße 47-49</dd>
                                                    <dd>D-04177 Leipzig</dd>
                                                    <dd>Germany</dd>
                                                </dl>
                                            </address>';
                                            } else {
                                                $content .= '    
                                            <p>Ihr "Suchtselbsthilfe-Regenbogen"-Team</p>
                                            <address>
                                                <dl>
                                                    <dt>E-Mail: ' .  $fromUser . '</dt>
                                                    <dt>Telefon: +49 341 444 222 1</dt>
                                                    <dt>Adresse:</dt><dd>Demmeringstraße 47-49</dd>
                                                    <dd>D-04177 Leipzig</dd>
                                                    <dd>Germany</dd>
                                                </dl>
                                            </address>';
                                                
                                            }
                                    $content .= getEmailSignature() . '
                               </body>
                                    </html>                                
                                    ';                                        

    $mail -> Body = $content;
    $mail -> send();
    unset( $mail );
}
class InformUser {

    private $pdo;
    private $message_behavior;
    private $fromRole;
    private $fromUser;
    private $fromEmail;
    private $fromName;
    private $toRole;
    private $toUser;
    private $usrArr;
    private $mail;
    private $mailException;
    private $message;
    private $isIntern;
    private $attachments = [];
    
    public function standardFunktion(  ) {
        $return = new \stdClass();
        try{
        } catch( Exception $e ) {
                $return -> success = false;
                $return -> message = "Fehler aufgetreten:" . $e -> getMessage() . ".";
        }        
        return $return;                            
    }
    public function __construct( $pdo, $message_behavior, $fromRole = 0, $fromUser = 0, $toRole = 0, $toUser = 0, $isIntern = true ) {
        $this -> pdo = $pdo; 
        $this -> message_behavior = $message_behavior;
        $this -> fromRole = $fromRole;
        $this -> fromUser = $fromUser;
        $this -> toRole = $toRole;
        $this -> toUser = $toUser;
        $this -> usrArr = [];
        if( $this -> toRole != 0 && $this -> toRole != "" ) {
            $this -> usrArr = $this -> getUsersForRole( $toRole ) -> data;                
        }
        if( $this -> toUser != 0 && $this -> toUser != "" ) {
            $tmp = $this -> getUserInfo( $toUser ) -> data;
        }
        $usrArr = [];
        if( isset( $tmp ) && count( $tmp ) > 0 ) {
            foreach( $tmp as $entry ) {
                if( !in_array( $entry, $this -> usrArr ) ) {
                    $usrArr[] = $entry;    
                }
            }    
        }
        $this -> usrArr = array_merge( $this -> usrArr, $usrArr );
        $tmp = $this -> getFromNameEmail( $this -> fromRole, $this -> fromUser );
        $this -> fromEmail = $tmp["email"];
        $this -> fromName = $tmp["name"];
        require_once __DIR__ . "/PHPMailer/Exception.php";
        require_once __DIR__ . "/PHPMailer/PHPMailer.php";
        require_once __DIR__ . "/Message.php";
        $this -> mail = new \PHPMailer\PHPMailer\PHPMailer();
        $this -> mailException = new \PHPMailer\PHPMailer\Exception();
        $this -> mail -> CharSet = "UTF-8";
        $this -> mail -> setFrom( $this -> fromEmail, $this -> fromName );
        $this -> mail -> isHtml(true);
        $this -> mail -> AddEmbeddedImage(__DIR__ . '/../images/logo.png', 'TBP', 'logo.png');
        $this -> message = new \Message();
        $this -> isIntern = $isIntern;
    }
    public function setFromNameEmail(){
        
    }
    public function addAttachment( $path, $name = '' ) {
        if( !is_file( $path ) || !is_readable( $path ) ) {
            throw new \RuntimeException( 'Anhang nicht lesbar: ' . $path );
        }
        $this -> attachments[] = [
            'path' => $path,
            'name' => $name !== '' ? $name : basename( $path )
        ];
        return $this;
    }
    public function clearAttachments() {
        $this -> attachments = [];
        return $this;
    }
    public function getFromNameEmail( $roleId, $userId ){
        $return = new \stdClass();
        if( $roleId != 0 ) {
            $q = "select sender as name, sender_email as email from role where id = $roleId";
            $s = $this -> pdo -> query( $q );
            $return -> data = $s -> fetchAll( PDO::FETCH_ASSOC );
        } else {
            $q = "select concat( firstname, ' ', lastname ) as name, email from user where id = $userId";
            $s = $this -> pdo -> query( $q );
            $return -> data = $s -> fetchAll( PDO::FETCH_ASSOC );    
        }
        return $return -> data[0];        
    }
    private function getToNameEmail( $roleId, $userId ) {
        $return = new \stdClass();
        if( $roleId != 0 ) {
            $q = "select sender, sender_email as email from role where id = $roleId";
            $s = $this -> pdo -> query( $q );
            $return -> data = $s -> fetchAll( PDO::FETCH_ASSOC );
        } else {
            $q = "select concat( firstname, ' ', lastname ) as name, email from user where id = $userId";
            $s = $this -> pdo -> query( $q );
            $return -> data = $s -> fetchAll( PDO::FETCH_ASSOC );    
        }
        return $return -> data[0];
    }    
    private function getUsersForRole( $id ) {
        $return = new \stdClass();
        try{
            $q = "select user.id, concat( firstname, ' ', lastname ) as name, email, opt_in from user, account where account.user_id = user.id and account.role_id = $id";
            $s = $this -> pdo -> query( $q );
            $return -> data = $s -> fetchAll( PDO::FETCH_ASSOC );
            /*
            $usr = $s -> fetchAll( PDO::FETCH_ASSOC );
            $q = "select role.id, sender as name, sender_email as email from role where id = $id";
            $s = $this -> pdo -> query( $q );
            $role = $s -> fetchAll( PDO::FETCH_ASSOC );
            $l = count( $usr );
            $i = 0;
            while( $i < $l ) {
                if( $role[0]["email"] == $usr[$i]["email"] ) {
                    unset( $usr[$i] );    
                }
                $i += 1;
            }
            
            $return -> data = array_merge( $usr, $role );
            */
            /*
            $q = "select id, sender as name, sender_email as email, false as opt_in from role where id = $id";
            $s = $this -> pdo -> query( $q );
            $r = $s -> fetchAll( PDO::FETCH_ASSOC );
            $return -> data = array_merge( $return -> data, $r );
            */
            $return -> success = true;
            $return -> message = "Die Daten wurden erfolgreich gelesen.";
        } catch( Exception $e ) {
                $return -> success = false;
                $return -> message = "Fehler aufgetreten:" . $e -> getMessage() . ".";
        }        
        return $return;                            
    }
    private function getUserInfo( $id ) {
        $return = new \stdClass();
        try{
            $q = "select user.id, concat( firstname, ' ', lastname ) as name, email, opt_in from user where id in ( $id )";
            $s = $this -> pdo -> query( $q );
            $return -> data = $s -> fetchAll( PDO::FETCH_ASSOC );
            $return -> success = true;
            $return -> message = "Die Daten wurden erfolgreich gelesen.";
        } catch( Exception $e ) {
                $return -> success = false;
                $return -> message = "Fehler aufgetreten:" . $e -> getMessage() . ".";
        }        
        return $return;                            
    }
    public function sendEmail( $title, $contentEmail, $toUserEmail, $toUserName, $isIntern, $addImages = [], $attachments = [] ) {
        $return = new \stdClass();
        try{
            $email_signature = __DIR__ . "/../inc/email_signature.inc"; // Name der Datei
            $handler = fopen($email_signature , "r");
            $email_signature_content = fread( $handler, filesize( $email_signature ) );
            fclose( $handler );
        $this -> mail = new \PHPMailer\PHPMailer\PHPMailer();
        $this -> mailException = new \PHPMailer\PHPMailer\Exception();
        $this -> mail -> CharSet = "UTF-8";
        $tmp = explode( "@", $toUserEmail );
        if( $tmp[1] === "gmail.com" || $tmp[1] === "googlemail.com" ) {
            mailGmail( $this -> fromEmail, $this -> fromName, $toUserEmail, $toUserName, $title, $title, $contentEmail, $isIntern, $attachments );
            return;
        } else  {
            $this -> mail -> setFrom( $this -> fromEmail, $this -> fromName );            
        }
        $this -> mail -> isHtml(true);
        $this -> mail -> AddEmbeddedImage(__DIR__ . '/../images/logo.png', 'TBP', 'logo.png');
        $l = count( $addImages );
        $i = 0;
        while( $i < $l ) {
            $tmp = explode( ";", $addImages[$i] );
            $this -> mail -> AddEmbeddedImage($tmp[0], $tmp[1], $tmp[2] );
            $i += 1;
        }
        foreach( $attachments as $attachment ) {
            if( isset( $attachment["path"] ) && is_file( $attachment["path"] ) ) {
                $this -> mail -> addAttachment( $attachment["path"], $attachment["name"] ?? basename( $attachment["path"] ) );
            }
        }
        
            $this -> mail -> addAddress( $toUserEmail, $toUserName );
            $this -> mail -> Subject = $title;
            $content = '<html>
                                    <body>
                                    <head>
                                        <title>Informations-E-Mail der Domain "Suchtselbsthilfe-Regenbogen"</title>
                                    </head>
                                        <img src="cid:TBP" alt="Logo" style="width: 150px">
                                        <h4>' . $title . '</h4>
                                        <h3>Hinweis</h3>
                                        ';
                                        if(  $isIntern ) {
                                            $content .= '<p>Dies ist eine automatisch erzeugte E-Mail. Bitte antworte nicht darauf.</p>';
                                        } else {
                                            $content .= '<p>Dies ist eine automatisch erzeugte E-Mail. Bitte antworten Sie nicht darauf.</p>';
                                        }
                                        $content .= '<h3>Inahlt</h3>
                        ' . $contentEmail . '
                                            <p>&nbsp;</p>
                                            ';
                                            if( $isIntern ) {
                                                $content .= '    
                                            <p>Dein "Suchtselbsthilfe-Regenbogen"-Team</p>
                                            <address>
                                                <dl>
                                                    <dt>E-Mail: ' . $this -> fromEmail . '</dt>
                                                    <dt>Telefon: +49 341 444 232 2</dt>
                                                    <dt>Adresse:</dt><dd>Demmeringstraße 47-49</dd>
                                                    <dd>D-04177 Leipzig</dd>
                                                    <dd>Germany</dd>
                                                </dl>
                                            </address>';
                                            } else {
                                                $content .= '    
                                            <p>Ihr "Suchtselbsthilfe-Regenbogen"-Team</p>
                                            <address>
                                                <dl>
                                                    <dt>E-Mail: ' .  $this -> fromEmail . '</dt>
                                                    <dt>Telefon: +49 341 444 222 1</dt>
                                                    <dt>Adresse:</dt><dd>Demmeringstraße 47-49</dd>
                                                    <dd>D-04177 Leipzig</dd>
                                                    <dd>Germany</dd>
                                                </dl>
                                            </address>';
                                                
                                            }
                                    $content .= getEmailSignature() . '
                               </body>
                                    </html>                                
                                    ';                                        

            $this -> mail -> Body = $content;
            $a = $this -> mail -> send();
            unset( $this -> mail );    
            return  $a;

        } catch( Exception $e ) {
                $return -> success = false;
                $return -> message = "Fehler aufgetreten:" . $e -> getMessage() . ".";
        }        
        return $return;                            
    }
    public function addAddress( $email, $name ){
        $this -> mail -> addAddress( $email, $name );    
    }
    public function addBCC( $email, $name ){
        $this -> mail -> addBCC( $email, $name );    
    }
    public function addImg( $path, $pattern, $name ){
        $this -> mail -> AddEmbeddedImage( $path, $pattern, $name );
    }
    public function sendUserInfo( $titleEmail, $titleMessage, $contentEmail, $contentMessage, $attachments = null ) {
        if( is_array( $attachments ) ) {
            $this -> attachments = $attachments;
        }
        $return = new \stdClass();
        try{
            switch( $this -> message_behavior ) {
                case "email":
                    $l = count( $this -> usrArr );
                    $i = 0;
                    while( $i < $l ) {
                        $r = $this -> sendEmail( $titleEmail, $contentEmail, $this -> usrArr[$i]["email"], $this -> usrArr[$i]["name"], $this -> isIntern, [], $this -> attachments );
                        $i += 1;
                    }                    
                break;
                case "message":
                    $tmp = explode( ",", $this -> toUser );
                    $l = count( $tmp );
                    $i = 0;
                    while( $i < $l ) {
                        $this -> message -> newMessage( $this -> pdo, $titleMessage, $contentMessage, $this -> fromRole, $this -> fromUser, $this -> toRole, $tmp[$i] );
                        $i += 1;
                    }
                break;
                case "both":
                    $l = count( $this -> usrArr );
                    $i = 0;
                    while( $i < $l ) {
                        $this -> sendEmail( $titleEmail, $contentEmail, $this -> usrArr[$i]["email"], $this -> usrArr[$i]["name"], $this -> isIntern, [], $this -> attachments );
                        $this -> message -> newMessage( $this -> pdo, $titleMessage, $contentMessage, $this -> fromRole, $this -> fromUser, 0, $this -> usrArr[$i]["id"] );
                        $i += 1;
                    }
                break;
                case "intelligent":
                break;    
            }
        } catch( Exception $e ) {
                $return -> success = false;
                $return -> message = "Fehler aufgetreten:" . $e -> getMessage() . ".";
        }        
        return $return;                            
    }
  
}
?>
