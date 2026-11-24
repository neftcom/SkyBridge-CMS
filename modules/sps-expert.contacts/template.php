<?php
if (!defined('DR')) {http_response_code(403);exit;}

$uri_pg = $Config->protocol.'://'.SERVER.'/'.$URI[1].'';
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
	<meta name="description" content="<?php $page->get_description();?>">
    <meta name="keywords" content="<?php $page->get_keywords();?>">
	<?php if(trim($Config->metaY)){echo $Config->metaY;}?>

    <title><?php $page->get_title();?></title>
	
	<meta property="og:locale" content="ru_RU">
	<meta property="og:type" content="website">
	<meta property="og:title" content="<?php $page->get_title();?>">
	<meta property="og:url" content="<?php echo $uri_pg;?>">
	<meta property="og:site_name" content="<?php $page->get_header();?>">
	
	<link rel="icon" href="<?php echo $Config->linkFavicon1;?>" type="image/svg+xml">
	<link rel="icon" href="<?php echo $Config->linkFavicon2;?>"  type="image/png">
	<link rel="apple-touch-icon" href="<?php echo $Config->linkFavicon2;?>">
	<meta name="msapplication-TileImage" content="<?php echo $Config->linkFavicon2;?>">

<style>
<?php require('style.min.css');?>
</style>
<?php 
$page->get_headhtml();
?>
<?php 
echo $Config->blockUp;
?>	

</head>
<body>

        <header class="header_body">

            <div class="container">
    
                <div class="header">
    
                    <a href="/" class="logo">
                        <img src="<?php echo $Config->linkLogo;?>" alt="">
                    </a>
            
                    <nav id="nav">
					
					<div class="hbr_menu">
                        <a href="#" id="open-menu"><img src="/modules/sps-expert/images/menu.svg" alt=""></a>
                    </div>
                    <div id="menu">
					<div class="cls-menu">&times;</div>	
                        <ul>							
						<?php 
							$page->get_menu('li');
						?>							
						</ul>
                     </div>  
                    </nav>

                </div>
    
            </div>
    
        </header>
		
    <div class="contacts">
		<main class="main_body">
            
            <div class="contact_body">

                <div class="container">

                    <p class="contact adress_title">Адрес:</p>

                    <p class="contact adress">
                        <?php echo $Config->address;?>                    
					</p>

                    <p class="contact number">тел: <?php echo $Config->numberPhone;?></p>
                    <p class="contact email"><?php $mail=htmlspecialchars($Config->emailAddress,ENT_QUOTES,'UTF-8'); if (filter_var($Config->emailAddress,FILTER_VALIDATE_EMAIL)) echo '<a style="color:inherit" href="mailto:'.$mail.'">'.$mail.'</a>'; else echo $mail;?></p>
                    <?php require_once DR.'/modules/contact-inbox/public.php'; echo sps_contact_public_links(); ?>

                    <a class="btn-send modal-link" href="javascript: void(0);" data-modal-id="1"><?php echo $Config->txtBtn2;?></a>

                </div>
                

            </div>

            <?php echo $Config->mapsAPI;?>

        </main>
		
		<footer class="footer_body">

            <div class="container">
            
            <p><?php $page->get_header();?> © <script>document.write("2021-" + new Date().getFullYear())</script></p>

            </div>
            
        </footer>

    </div>

	<div class="modal-overlay" data-modal-id="1">
         <div class="modal-table">
             <div class="modal-table-cell">
                 <div class="modal">
                    <div class="modal__close"></div>

                    <div class="request__form">

					<p class="modal_title"><span>Остались вопросы?</span><br>Напишите нам!</p>					
					
                    
                        <div class="request" id="request">
	                        <div class="request_input">
		                        <p><input size="40" id="your_name" placeholder="Ваше имя" value="" type="text" name="your_name"></p>
	                        </div>
	                        <div class="request_input">
		                        <p><input class="phone" type="text" value="" name="your_number" id="your_number" size="40" placeholder="Телефон"></p>
	                        </div>
	                        <div class="request_input">
		                        <p><input size="40" id="your_email" placeholder="e-mail" value="" type="email" name="your_email"></p>
	                        </div>
	                        <div class="request_input">
		                        <p><textarea cols="40" rows="10" id="your_comment" placeholder="Комментарий..." name="your_comment"></textarea></p>
	                        </div>
                        </div>
                        <div class="request__flex">
	                        <p class="request__policy">Нажимая кнопку «Отправить», Вы соглашаетесь с <a href="/fz152" target="_blank">условиями обработки и хранения персональных данных</a><a class="modal-close modal-link2" href="javascript: void(0);" data-modal-id="2"> компании</a></p>
                        </div>
                        <div class="request__send">
	                        <p><input id="btn-form" type="submit" value="Отправить"></p>
                        </div>
                    

                    </div>					
                                    
                </div>
            </div>
        </div>
    </div>
	
	<div class="modal-overlay2" data-modal-id="2">
         <div class="modal-table2">
             <div class="modal-table-cell2">
                 <div class="modal2">
                    <div class="modal__close2 modal-link" data-modal-id="1"></div>
		
                <div class="policy_content">

                <p class="modal_title">ООО «СПС-ЭКСПЕРТИЗА»</p>
    
                <div class="policy__content">
    
                <?php include(DR.'/data/pages/page_data.dat');?>

                </div>
				
				<div class="modal__close3 modal-link" data-modal-id="1">Закрыть</div>

            </div>

                </div>
            </div>
        </div>
    </div>			

<script src="/modules/sps-expert/jquery-3.6.0.min.js"></script>
<script src="/modules/sps-expert.contacts/jquery.maskedinput.js"></script>
<script src="/modules/sps-expert.contacts/main.js"></script>
<script>
setTimeout(function(){
$('.map').addClass('visible');
}, 800);
</script>

<?php 
$page->get_endhtml();
?>
<?php 
echo $Config->blockDown;
?> 
</body>
</html>