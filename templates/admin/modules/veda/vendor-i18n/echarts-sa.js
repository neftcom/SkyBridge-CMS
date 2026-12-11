// SPDX-License-Identifier: MIT
// Sanskrit labels for Gregorian dates and ECharts interface controls.
export default {
    time:{
        month:['जनवरी','फेब्रुवरी','मार्च','एप्रिल','मे','जून','जुलाई','अगस्त','सेप्टेम्बर','अक्टोबर','नवम्बर','डिसेम्बर'],
        monthAbbr:['जन','फेब्रु','मार्च','एप्रि','मे','जून','जुला','अग','सेप्टे','अक्टो','नव','डिसे'],
        dayOfWeek:['रविवासरः','सोमवासरः','मङ्गलवासरः','बुधवासरः','गुरुवासरः','शुक्रवासरः','शनिवासरः'],
        dayOfWeekAbbr:['रवि','सोम','मङ्गल','बुध','गुरु','शुक्र','शनि']
    },
    legend:{selector:{all:'सर्वाणि',inverse:'चयनं विपरिवर्तयतु'}},
    toolbox:{
        brush:{title:{rect:'आयतक्षेत्रं चिनोतु',polygon:'बहुभुजक्षेत्रं चिनोतु',lineX:'क्षैतिजचयनम्',lineY:'ऊर्ध्वचयनम्',keep:'चयनं धारयतु',clear:'चयनम् अपाकरोतु'}},
        dataView:{title:'दत्तदृश्यम्',lang:['दत्तदृश्यम्','पिदधातु','नवीकरोतु']},
        dataZoom:{title:{zoom:'आवर्धनम्',back:'पूर्वमानं पुनः स्थापयतु'}},
        magicType:{title:{line:'रेखाचित्रम्',bar:'स्तम्भचित्रम्',stack:'सञ्चितस्तम्भाः',tiled:'पृथक् स्तम्भाः'}},
        restore:{title:'पूर्वस्थितिं पुनः स्थापयतु'},
        saveAsImage:{title:'चित्रं रक्षतु',lang:['चित्ररक्षणार्थं दक्षिणकुञ्चिकां नुदतु']}
    },
    series:{typeNames:{pie:'वृत्तांशचित्रम्',bar:'स्तम्भचित्रम्',line:'रेखाचित्रम्',scatter:'बिन्दुचित्रम्',effectScatter:'प्रभावयुक्तबिन्दुचित्रम्',radar:'अरीयचित्रम्',tree:'वृक्षचित्रम्',treemap:'वृक्षमानचित्रम्',boxplot:'पेटिकाचित्रम्',candlestick:'दीपदण्डचित्रम्',k:'दीपदण्डचित्रम्',heatmap:'तापमानचित्रम्',map:'मानचित्रम्',parallel:'समान्तरनिर्देशाङ्काः',lines:'रेखाः',graph:'सम्बन्धजालम्',sankey:'प्रवाहचित्रम्',funnel:'क्रमसङ्कोचचित्रम्',gauge:'मापकः',pictorialBar:'चित्रस्तम्भः',themeRiver:'विषयप्रवाहः',sunburst:'वृत्तीयश्रेणीचित्रम्',custom:'विशिष्टचित्रम्',chart:'आलेखः'}},
    aria:{
        general:{withTitle:'«{title}» इत्यालेखः',withoutTitle:'आलेखः'},
        series:{single:{prefix:'',withName:' प्रकारः {seriesType}, नाम {seriesName}।',withoutName:' प्रकारः {seriesType}।'},
            multiple:{prefix:' श्रेणीसङ्ख्या {seriesCount}।',withName:' श्रेणी {seriesId}, प्रकारः {seriesType}, नाम {seriesName}।',withoutName:' श्रेणी {seriesId}, प्रकारः {seriesType}।',separator:{middle:' ',end:'।'}}},
        data:{allData:'दत्तानि ',partialData:'प्रथमानि {displayCnt} मूल्यानि ',withName:'{name} — {value}',withoutName:'{value}',separator:{middle:', ',end:'। '}}
    }
};
