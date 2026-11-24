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

$(document).ready(function() {

$('.modal-link').on('click', function() {
$('.modal-overlay[data-modal-id="'+$(this).data('modal-id')+'"]').addClass('modal-overlay_visible');
});

$('.modal__close').on('click', function() { 
$('.modal-overlay').removeClass('modal-overlay_visible');
document.getElementById("your_name").value = '';
document.getElementById("your_email").value = '';
document.getElementById("your_number").value = '';
document.getElementById("your_comment").value = '';
});
$('.modal-close').on('click', function() { 
$('.modal-overlay').removeClass('modal-overlay_visible');
});

$(document).on("click", function(e) {
if(!$(e.target).closest('.modal').length && !$(e.target).closest('.modal-link').length) {
$('.modal-overlay').removeClass('modal-overlay_visible');
document.getElementById("your_name").value = '';
document.getElementById("your_email").value = '';
document.getElementById("your_number").value = '';
document.getElementById("your_comment").value = '';
}
});
});
$(document).ready(function() {

$('.modal-link2').on('click', function() {
$('.modal-overlay2[data-modal-id="'+$(this).data('modal-id')+'"]').addClass('modal-overlay_visible2');
});

$('.modal__close2').on('click', function() { 
$('.modal-overlay2').removeClass('modal-overlay_visible2');
});
$('.modal__close3').on('click', function() { 
$('.modal-overlay2').removeClass('modal-overlay_visible2');
});

$(document).on("click", function(e) {
if(!$(e.target).closest('.modal2').length && !$(e.target).closest('.modal-link2').length) {
$('.modal-overlay2').removeClass('modal-overlay_visible2');
}
});
});

$('#btn-form').click(function(){
var button=$(this); if(button.prop('disabled')) return; button.prop('disabled',true);
var your_name = $('#your_name').val();
var your_email = $('#your_email').val();
var your_number = $('#your_number').val();
var your_comment = $('#your_comment').val();
	
$.ajax({
  url: '/modules/sps-expert.contacts/send.php',
  type: 'post',
  complete: function(){button.prop('disabled',false);},
  dataType: 'json',
  data: {'your_name': your_name, 'your_email': your_email, 'your_number': your_number, 'your_comment': your_comment},
  error: function(){alert('Не удалось подтвердить прием обращения.');},
  success: function(data) {
	if(data.ok == 'S'){alert('Обращение сохранено и передано на обработку.');}
    if(data.ok == 'R'){alert('Слишком много обращений. Попробуйте позже.');}
    if(data.ok == 'M'){alert('Не удалось сохранить обращение. Попробуйте позже.');}
    if(data.ok == 'A'){alert('Ваше сообщение отправлено.');}
    if(data.ok == 'B'){alert('Введите Ваше имя');}
    if(data.ok == 'C'){alert('Имя введено некорректно');}
    if(data.ok == 'D'){alert('Введите номер телефона');}
    if(data.ok == 'F'){alert('Номер телефона введен некорректно');}	
	if(data.ok == 'G'){alert('Введите текст комментария');}
	if(data.ok == 'H'){alert('Введите email');}
    if(data.ok == 'K'){alert('Email введен некорректно');}
  }
});
});

$(function($){
$(".phone").mask("+7 (999) 999-9999");
});