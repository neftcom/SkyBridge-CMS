<?php
if (!defined('DR')) {http_response_code(403);exit;}

if($URI[1] == 'index'){
$uri_pg = $Config->protocol.'://'.SERVER.'/';
}else{
if(isset($URI[2])){	
$uri_pg = $Config->protocol.'://'.SERVER.'/'.$URI[1].'/'.$URI[2].'';
}else{
$get = '';
if(isset($_GET['id-news'])){$get = '?id-news='.$_GET['id-news'].'';}
if(isset($_GET['id-jobs'])){$get = '?id-jobs='.$_GET['id-jobs'].'';}
if(isset($_GET['id-scientific'])){$get = '?id-scientific='.$_GET['id-scientific'].'';}	
$uri_pg = $Config->protocol.'://'.SERVER.'/'.$URI[1].''.$get.'';
}
if($URI[1] == 'fz152'){$class1 = '<h1 class="fz152">';}else{$class1 = '<h1>';}
}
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

        <main class="page-body">

            <div class="container">
			
			    <?php echo $class1;?><?php $page->get_name();?></h1>
        
		            <?php $page->get_content();?>
					
					<?php if($URI[1] == 'services'){echo '<div class="referens-list"><a href="'.$Snippet->presentation.'" target="_blanr">Презентация</a></div>';};?>
				
			</div>
			
		</main>



		<footer class="footer_body">

            <p><?php $page->get_header();?> © <script>document.write("2021-" + new Date().getFullYear())</script></p>
            
        </footer>

	

<script src="/modules/sps-expert/jquery-3.6.0.min.js"></script>
<script>
$(document).ready(function () {
  var menuBlock = $('#menu');
  $(document).on('click', '#open-menu', function () {
    menuBlock.slideToggle();
    return false;
  });
  $(document).on('click', '.cls-menu', function () {
    menuBlock.slideToggle();
    return false;
  });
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