// SPDX-License-Identifier: MIT
// Belarusian language data for the ECharts locale API, owned by SkyBridge.
export default {
    time:{
        month:['студзень','люты','сакавік','красавік','май','чэрвень','ліпень','жнівень','верасень','кастрычнік','лістапад','снежань'],
        monthAbbr:['сту','лют','сак','кра','май','чэр','ліп','жні','вер','кас','ліс','сне'],
        dayOfWeek:['нядзеля','панядзелак','аўторак','серада','чацвер','пятніца','субота'],
        dayOfWeekAbbr:['нд','пн','аў','ср','чц','пт','сб']
    },
    legend:{selector:{all:'Усе',inverse:'Інверсія'}},
    toolbox:{
        brush:{title:{rect:'Прамавугольнае вылучэнне',polygon:'Вылучэнне ласо',lineX:'Гарызантальнае вылучэнне',lineY:'Вертыкальнае вылучэнне',keep:'Захаваць вылучэнне',clear:'Ачысціць вылучэнне'}},
        dataView:{title:'Прагляд даных',lang:['Прагляд даных','Закрыць','Абнавіць']},
        dataZoom:{title:{zoom:'Маштаб',back:'Скінуць маштаб'}},
        magicType:{title:{line:'Лінейны графік',bar:'Слупковая дыяграма',stack:'Скласці',tiled:'Размясціць асобна'}},
        restore:{title:'Аднавіць'},
        saveAsImage:{title:'Захаваць выяву',lang:['Націсніце правай кнопкай, каб захаваць выяву']}
    },
    series:{typeNames:{pie:'Кругавая дыяграма',bar:'Слупковая дыяграма',line:'Лінейны графік',scatter:'Дыяграма рассейвання',effectScatter:'Дыяграма з эфектамі',radar:'Радарная дыяграма',tree:'Дрэва',treemap:'Карта дрэва',boxplot:'Дыяграма размаху',candlestick:'Свячная дыяграма',k:'Свячная дыяграма',heatmap:'Цеплавая карта',map:'Карта',parallel:'Паралельныя каардынаты',lines:'Лініі',graph:'Граф сувязяў',sankey:'Дыяграма Сэнкі',funnel:'Варонка',gauge:'Індыкатар',pictorialBar:'Вобразная слупковая дыяграма',themeRiver:'Паток тэм',sunburst:'Кальцавая іерархія',custom:'Карыстальніцкая дыяграма',chart:'Дыяграма'}},
    aria:{
        general:{withTitle:'Дыяграма «{title}»',withoutTitle:'Дыяграма'},
        series:{single:{prefix:'',withName:' Тып: {seriesType}, назва: {seriesName}.',withoutName:' Тып: {seriesType}.'},
            multiple:{prefix:'. Колькасць шэрагаў: {seriesCount}.',withName:' Шэраг {seriesId}: {seriesType}, {seriesName}.',withoutName:' Шэраг {seriesId}: {seriesType}.',separator:{middle:' ',end:'.'}}},
        data:{allData:'Даныя: ',partialData:'Першыя {displayCnt} элементаў: ',withName:'{name}: {value}',withoutName:'{value}',separator:{middle:', ',end:'. '}}
    }
};
