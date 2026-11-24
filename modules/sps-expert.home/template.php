<?php
$uri_pg = $Config->protocol.'://'.SERVER.'/';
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
	
<?php 
$page->get_headhtml();?>
<link href="/modules/gratitude/owl.carousel.css" rel="stylesheet">	
<style><?php require('style.min.css');?></style>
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
		
		<div class="header_banner">

            <div class="container">

                <div class="header-banner_content">

                    <p class="hc_title"><?php echo $Config->headerBanner;?></p>
                    <p class="hc_text"><?php echo $Config->titrBanner;?></p>
                    <a class="hc_btn modal-link" href="javascript: void(0);" data-modal-id="1"><?php echo $Config->txtBtn;?></a>
					<p class="hc_rss">
					    <a href="/news-rss.xml" title="RSS-лента Новости" target="_blank"><i class="rss-icon"></i>Новости</a>
						<a href="/jobs-rss.xml" title="RSS-лента Работа" target="_blank"><i class="rss-icon"></i>Работа</a>
						<a href="/scientific-rss.xml" title="RSS-лента НТД" target="_blank"><i class="rss-icon"></i>НТД</a>
					</p>
                    
                </div>

            </div>

        </div>

        <div class="specialty">

            <div class="container">
								       
		            <?php $page->get_content();?>
				
			</div>
			
		</div>

		<div class="our-advantages">

            <div class="row">
			
			<h2>Наши компетенции</h2>

                <div class="list">
				
				<?php 
				$arr_file = file(DR.'/data/storage/module.advantages/list.dat');
                $nom = count($arr_file);
				
				for($i=0;$i<$nom ;$i++){
                $cfg_file = explode('^',$arr_file[$i]);
				?>
				
				<div class="item">

                    <div class="item-circle">
                        <img src="<?php echo $cfg_file[2];?>" alt="">  
                    </div>

                    <div class="item-text">
						<p class="advantage_title">
						<?php echo $cfg_file[1];?>
						</p>
					</div>

                </div>
				
                <?php }?>				

                </div>

            </div>

        </div>
		
	<?php 
	extract(sps_fields(DR.'/modules/gratitude/cfg.dat',['name_section','amt_reviews','show_section']));
	
	if($amt_reviews >= 2){$num = 2;}else{$num = 1;}
	
	if($show_section == 1){
	?>
	
	<div class="reviews">
	<div class="container">
    <h2><?php echo $name_section;?></h2>	
    <div class="owl-box">
	<div class="owl-carousel owl-theme">
	<?php 
	$arr_file = file(DR.'/data/storage/module.gratitude/list.dat');
    $nom = count($arr_file);
	
	for($i=0;$i<$nom ;$i++){
    $cfg_file = explode('^',$arr_file[$i]);
	?>
	
	<div class="item">
		<div class="skrin">
		    <a href="<?php echo $cfg_file[3];?>" title="Читать весь отзыв" target="_blank"><img src="<?php echo $cfg_file[2];?>" alt=""></a>
		</div>

        <h3><?php echo $cfg_file[1];?></h3>
		
	</div>
		
	<?php }?>
	
	</div>
</div>
</div>		
</div>		
	<?php }?>	
		

		<footer class="footer_body">

            <p><?php $page->get_header();?> © <script>document.write("2021-" + new Date().getFullYear())</script></p>
            
        </footer>

		<div class="modal-overlay" data-modal-id="1">
         <div class="modal-table">
             <div class="modal-table-cell">
                 <div class="modal">
                    <div class="modal__close"></div>

                    <div class="request__form">

					<p class="modal_title">Заявка на консультацию</p>					
					
                    
                        <?php require_once DR.'/modules/contact-inbox/public.php'; echo sps_contact_public_links(); ?>
                        <div class="request">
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
	                        <p class="request__policy">Нажимая кнопку «Отправить», Вы соглашаетесь с <a href="/fz152" target="_blank">условиями обработки и хранения персональных данных </a><a class="modal-close modal-link2" href="javascript: void(0);" data-modal-id="2"> компанией</a></p>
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
    
                <?php include(DR.'/data/pages/page_includes.dat');?>
				
                </div>
				
				<div class="modal__close3 modal-link" data-modal-id="1">Закрыть</div>

            </div>

                </div>
            </div>
        </div>
    </div>			

<script src="/modules/sps-expert/jquery-3.6.0.min.js"></script>
<script src="/modules/sps-expert.home/jquery.maskedinput.js"></script>
<script src="/modules/sps-expert.home/main.js"></script>

<script src="/modules/gratitude/owl.carousel.js"></script>
<script>
setTimeout(function(){
$('.owl-box').addClass('visible');
}, 300);

$(document).ready(function() {
var owl = $('.owl-carousel');
owl.owlCarousel({
margin: 10,
nav: true,
loop: true,
responsive: {
0: {
items: 1
},
600: {
items: <?php echo $num;?>
},
1000: {
items: <?php echo $amt_reviews;?>
}
}
})
})
</script>
<?php 
$page->get_endhtml();
?>
<?php 
echo $Config->blockDown;
?> 
</body>
</html>