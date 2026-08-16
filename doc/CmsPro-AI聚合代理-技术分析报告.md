# CmsPro-AI鑱氬悎浠ｇ悊-鎶€鏈垎鏋愭姤鍛?
> **鎶ュ憡鏃ユ湡**锛?026-08-16  
> **鍒嗘瀽瀵硅薄**锛歚cmspro.aiproxy` v3.5.2  
> **鎶ュ憡鎬ц川**锛氬伐绋嬪璁″揩鐓э紙闈炰骇鍝佹枃妗ｏ紝鍙嶆槧鏌愪竴鏃跺埢浠ｇ爜鐘舵€侊級  
> **鍒嗘瀽渚濇嵁**锛欳msPro-v5-搴旂敤寮€鍙戞枃妗ｃ€佸簲鐢ㄨ鍥捐鑼冦€丆MSPRO PHP 寮€鍙戠紪鐮佽鑼?
---

## 鐩綍

1. [搴旂敤姒傝](#涓€搴旂敤姒傝)
2. [鏋舵瀯璁捐](#浜屾灦鏋勮璁?
3. [鏍稿績涓氬姟娴佺▼](#涓夋牳蹇冧笟鍔℃祦绋?
4. [妯″潡鍒嗘瀽](#鍥涙ā鍧楀垎鏋?
5. [瑙勮寖鍚堣鎬ф鏌(#浜旇鑼冨悎瑙勬€ф鏌?
6. [娴嬭瘯瑕嗙洊](#鍏祴璇曡鐩?
7. [闂涓庢敼杩涘缓璁甝(#涓冮棶棰樹笌鏀硅繘寤鸿)
8. [鎬讳綋璇勪环](#鍏€讳綋璇勪环)

---

## 涓€銆佸簲鐢ㄦ瑙?
| 灞炴€?| 鍊?|
|------|-----|
| 搴旂敤 ID | `cmspro.aiproxy` |
| 搴旂敤鍚嶇О | AI 鑱氬悎浠ｇ悊 |
| 鐗堟湰 | 3.5.2 |
| 搴旂敤绫诲瀷 | 绯荤粺绾т唬鐞嗘湇鍔″簲鐢?|
| 浠ｇ爜瑙勬ā | ~5000+ 琛?PHP锛?1 妯″瀷 + 16 鏈嶅姟 + 13 绠＄悊鎺у埗鍣?+ 3 浠ｇ悊鎺у埗鍣?+ 33 杩佺Щ + 23 瑙嗗浘 + 10 娴嬭瘯锛?|
| 鍛藉悕绌洪棿 | `App\Apps\CmsproAiproxy` |
| 鏁版嵁琛ㄥ墠缂€ | `app_cmspro_aiproxy_` |

### 鏍稿績瀹氫綅

CmsproAiproxy 鏄竴涓?AI 澶氫緵搴斿晢鑱氬悎浠ｇ悊搴旂敤锛岄€氳繃缁熶竴鍏ュ彛鍏煎涓夌涓绘祦 AI API 鍗忚锛圤penAI / Anthropic / Gemini锛夛紝鍦ㄥ簳灞傚鎺ュ瀹朵緵搴斿晢涓婃父娓犻亾锛屽疄鐜帮細

- 澶氬崗璁叆绔?鈫?缁熶竴涓棿灞傦紙Canonical锛夆啋 澶氫緵搴斿晢鍑虹珯
- 鍒嗙被璺敱 + 浼樺厛绾ч檷绾?+ 鐔旀柇淇濇姢 + 澶?Key 姹犺皟搴?+ Key 绾ц妭娴?- 429 鍒嗘祦澶勭悊锛堟櫘閫氶檺娴?vs 棰濆害鑰楀敖锛夈€佸叏灞€閲嶈瘯棰勭畻銆乹uota 杩炲嚮姝㈡崯
- 鐢ㄦ埛绔嚜鍔╁瘑閽ョ敵璇?+ 鍒嗙粍閰嶉鍊嶇巼

---

## 浜屻€佹灦鏋勮璁?
### 2.1 鍥涘眰鏋舵瀯

```
鈹屸攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹?鈹?                       瀹㈡埛绔姹傚眰                                  鈹?鈹?  OpenAI SDK / Anthropic SDK / Gemini SDK / curl                    鈹?鈹斺攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹?           鈹?             鈹?             鈹?     鈹屸攢鈹€鈹€鈹€鈹€鈻尖攢鈹€鈹€鈹€鈹? 鈹屸攢鈹€鈹€鈹€鈹€鈹€鈻尖攢鈹€鈹€鈹€鈹€鈹?鈹屸攢鈹€鈹€鈹€鈻尖攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹?     鈹?OpenAI   鈹? 鈹?Anthropic  鈹?鈹?Gemini         鈹?     鈹?Inbound  鈹? 鈹?Inbound    鈹?鈹?Inbound        鈹? 鈫?鍏ョ珯鍗忚灞?     鈹?Protocol 鈹? 鈹?Protocol   鈹?鈹?Protocol       鈹?     鈹斺攢鈹€鈹€鈹€鈹€鈹攢鈹€鈹€鈹€鈹? 鈹斺攢鈹€鈹€鈹€鈹€鈹€鈹攢鈹€鈹€鈹€鈹€鈹?鈹斺攢鈹€鈹€鈹€鈹攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹?           鈹?             鈹?             鈹?           鈹斺攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹尖攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹?                          鈻?              鈹屸攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹?              鈹? CanonicalRequest     鈹? 鈫?缁熶竴涓棿妯″瀷
              鈹? CanonicalStreamEvent 鈹?              鈹? StreamFormatter      鈹?              鈹斺攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹?                          鈻?         鈹屸攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹?         鈹?       ProxyService                鈹? 鈫?鏍稿績璋冨害灞?         鈹? (璺敱 / 闄嶇骇 / 鐔旀柇 / Key璋冨害)     鈹?         鈹斺攢鈹€鈹攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹?            鈹?              鈹?     鈹屸攢鈹€鈹€鈹€鈹€鈹€鈻尖攢鈹€鈹€鈹€鈹€鈹€鈹?鈹屸攢鈹€鈹€鈹€鈻尖攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹?     鈹?Ability     鈹?鈹?ChannelKey    鈹?     鈹?Service     鈹?鈹?Service       鈹? 鈫?鏀拺鏈嶅姟
     鈹?(璺敱閫夋嫨)   鈹?鈹?(Key姹犺皟搴?    鈹?     鈹斺攢鈹€鈹€鈹€鈹€鈹€鈹攢鈹€鈹€鈹€鈹€鈹€鈹?鈹斺攢鈹€鈹€鈹€鈹攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹?            鈹?              鈹?     鈹屸攢鈹€鈹€鈹€鈹€鈹€鈻尖攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈻尖攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹?     鈹?     娓犻亾 (Channel) + Key 姹?       鈹?     鈹斺攢鈹€鈹€鈹€鈹€鈹€鈹攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹?            鈻?     鈹屸攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹?     鈹?       鍑虹珯鍗忚灞?                    鈹?     鈹? OpenAI / Anthropic / Gemini Adapter 鈹?     鈹斺攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹攢鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹€鈹?                    鈻?              涓婃父 AI 渚涘簲鍟?```

### 2.2 鐩綍缁撴瀯

```
CmsproAiproxy/
鈹溾攢鈹€ manifest.json              # 搴旂敤娓呭崟锛堣彍鍗?鏉冮檺/閰嶇疆锛?鈹溾攢鈹€ ServiceProvider.php        # 搴旂敤鍏ュ彛锛堣矾鐢?瑙嗗浘/瀹氭椂浠诲姟娉ㄥ唽锛?鈹溾攢鈹€ Install.php                 # 瀹夎/鍗歌浇/鍗囩骇锛堣縼绉荤鐞嗭級
鈹溾攢鈹€ Config/aiproxy.php          # 榛樿閰嶇疆
鈹溾攢鈹€ Routes/                     # 5 涓矾鐢辨枃浠?鈹?  鈹溾攢鈹€ proxy.php               #   浠ｇ悊 API锛? 鍗忚鍏ョ珯锛?鈹?  鈹溾攢鈹€ admin.php               #   鍚庡彴椤甸潰
鈹?  鈹溾攢鈹€ admin_api.php           #   鍚庡彴 RESTful API
鈹?  鈹溾攢鈹€ user.php                #   鐢ㄦ埛绔〉闈?鈹?  鈹斺攢鈹€ user_api.php            #   鐢ㄦ埛绔?API
鈹溾攢鈹€ Controllers/
鈹?  鈹溾攢鈹€ AiproxyController.php   #   OpenAI 鍏ョ珯浠ｇ悊
鈹?  鈹溾攢鈹€ AnthropicProxyController.php
鈹?  鈹溾攢鈹€ GeminiProxyController.php
鈹?  鈹溾攢鈹€ Admin/ (13 涓?           #   鍚庡彴绠＄悊鎺у埗鍣?鈹?  鈹斺攢鈹€ User/ (2 涓?             #   鐢ㄦ埛绔帶鍒跺櫒
鈹溾攢鈹€ Services/ (16 涓?            #   涓氬姟鏈嶅姟灞?鈹?  鈹溾攢鈹€ ProxyService.php        #   鈽呮牳蹇冭皟搴︼紙1233 琛岋級
鈹?  鈹溾攢鈹€ ChannelKeyService.php   #   Key 姹犺皟搴?鈹?  鈹溾攢鈹€ CircuitBreakerService.php
鈹?  鈹溾攢鈹€ HealthCheckService.php
鈹?  鈹溾攢鈹€ AbilityService.php      #   璺敱閫夋嫨
鈹?  鈹溾攢鈹€ QuotaService.php
鈹?  鈹溾攢鈹€ ApiKeyService.php
鈹?  鈹溾攢鈹€ ChannelService.php
鈹?  鈹斺攢鈹€ ... (8 涓?CRUD 鏈嶅姟)
鈹溾攢鈹€ Adapters/ (4 涓?             #   涓婃父閫傞厤鍣?鈹溾攢鈹€ InboundProtocols/ (3 涓?     #   鍏ョ珯鍗忚瑙ｆ瀽
鈹溾攢鈹€ OutboundProtocols/ (3 涓?    #   鍑虹珯鍗忚鏋勯€?鈹溾攢鈹€ Support/Canonical/ (3 涓?    #   缁熶竴涓棿妯″瀷
鈹溾攢鈹€ Middleware/RequestRateLimit.php
鈹溾攢鈹€ Models/ (11 涓?              #   Eloquent 妯″瀷
鈹溾攢鈹€ Migrations/ (33 涓?         #   鏁版嵁搴撹縼绉?鈹溾攢鈹€ Views/Admin/ (23 涓?blade)   #   鍚庡彴瑙嗗浘
鈹溾攢鈹€ Views/User/ (2 涓?blade)     #   鐢ㄦ埛绔鍥?鈹溾攢鈹€ Tests/ (10 涓祴璇?+ 鍘嬫祴鑴氭湰)
鈹斺攢鈹€ doc/ (3 浠芥枃妗?
```

---

## 涓夈€佹牳蹇冧笟鍔℃祦绋?
### 3.1 浠ｇ悊璇锋眰瀹屾暣娴佺▼

```mermaid
flowchart TD
    A[瀹㈡埛绔姹俔 --> B{鍗忚璇嗗埆}
    B -->|OpenAI| C[AiproxyController]
    B -->|Anthropic| D[AnthropicProxyController]
    B -->|Gemini| E[GeminiProxyController]

    C --> F[validateGlobalApiKey]
    D --> F
    E --> F

    F -->|鍏ㄥ眬瀵嗛挜| G[ApiKeyService.validateBearerToken]
    F -->|澶辫触| H[401 Unauthorized]

    G -->|楠岃瘉閫氳繃| I[InboundProtocol.parse]
    G -->|澶辫触| H

    I --> J[ProxyService.chatCompletions]

    J --> K[AbilityService.getChannel\n浼樺厛绾?鏉冮噸+鍋ュ悍鍥犲瓙鍔犳潈]
    K -->|鍛戒腑| L[ChannelKeyService.getNextEnabledKey]
    K -->|鏈懡涓瓅 M[503 鏃犲彲鐢ㄦ笭閬揮

    L -->|鏈?Key| N[QuotaService.checkQuota]
    L -->|鏃?Key| O[闄嶇骇鍒板€欓€夋笭閬揮

    N -->|閰嶉鍏呰冻| P[OutboundProtocol.buildPayload]
    N -->|閰嶉涓嶈冻| O

    P --> Q[Adapter.chatCompletionsStream\n杩炴帴涓婃父]
    Q -->|杩炴帴澶辫触| R{闄嶇骇鍒ゆ柇}
    Q -->|娴佸紡鍝嶅簲| S[handleStreamResponse\n鈫?StreamFormatter]

    R -->|杩炴帴灞傚け璐 O
    R -->|429 闄愭祦| T[classifyKeyDisable\n鍒嗙被绂佺敤]
    R -->|5xx 閿欒| O

    T -->|quota鑰楀敖| U[绂佺敤Key\nquota_disable_minutes]
    T -->|鏅€氶檺娴亅 V[鐭湡绂佺敤\nRetry-After]

    O --> W{max_fallback_channels\n+ max_total_attempts}
    W -->|棰勭畻鍐厊 K
    W -->|棰勭畻鑰楀敖| X[503 闄嶇骇澶辫触]

    S --> Y[QuotaService.consumeQuota]
    Y --> Z[recordLog\n璁板綍缁撴瀯鍖栨棩蹇梋
    Z --> AA[瀹㈡埛绔搷搴擼
```

### 3.2 闄嶇骇鏈哄埗璇﹁В

| 缁村害 | 鏈哄埗 | 閰嶇疆椤?|
|------|------|--------|
| 娓犻亾绾ч檷绾?| 涓绘笭閬撳け璐?鈫?鍊欓€夋笭閬撳垪琛ㄦ寜浼樺厛绾?鏉冮噸鎺掑簭閫愪釜灏濊瘯 | `max_fallback_channels`锛堥粯璁?3锛?|
| 鍏ㄥ眬閲嶈瘯棰勭畻 | 鍗曡姹傛渶澶у皾璇曟鏁伴檺鍒讹紙涓?鍊欓€夛級 | `max_total_attempts`锛堥粯璁?6锛?|
| Key 绾ч檷绾?| 澶?Key 娓犻亾鍐?Key 杞锛岃繛鎺ュ眰澶辫触涓嶅垏 Key 鐩存帴闄嶇骇娓犻亾 | 鈥?|
| 429 鍒嗙被姝㈡崯 | quota 绫?429 绂佺敤 Key 330 鍒嗛挓锛屾櫘閫?429 鐭湡 60s | `quota_disable_minutes` |
| quota 杩炲嚮姝㈡崯 | 娓犻亾绾у叡浜師瀛愯鏁板櫒锛?20s 绐楀彛锛夛紝杩炵画 quota 429 杈鹃槇鍊艰烦杩囪娓犻亾 | 鈥?|
| 鐔旀柇淇濇姢 | 杩炵画澶辫触 3 娆¤嚜鍔ㄧ啍鏂紝鍐峰嵈 5 鍒嗛挓鍚庡崐寮€鎭㈠ | `auto_ban` |
| 鎵嬪姩绂佺敤 | `disabled_source=manual` 涓嶈鑷姩鎭㈠ | 鈥?|

### 3.3 Key 姹犺皟搴︽満鍒?
| 鏈哄埗 | 瀹炵幇 |
|------|------|
| Key 鍚屾 | `syncChannelKeys` 鈥?md5 鎸囩汗宸噺鍚屾锛屼繚鐣欒繍琛岀姸鎬侊紝key_index 閲嶆帓 |
| 璋冨害妯″紡 | 杞锛坄pickPolling`锛? 闅忔満锛坄pickRandomWithThrottle`锛?|
| Key 绾ц妭娴?| `acquireKeyLease` 鈥?Cache::add 鍘熷瓙绉熺害锛孴TL = 鏈€灏忓鐢ㄩ棿闅?|
| 娓犻亾绾ч椄闂?| `acquireChannelSlot` 鈥?缁勭骇 RPM 闄愭祦 Cache::add |
| 榛樿闂撮殧 | Key 绾?2s锛堣寖鍥?0-60锛夛紝娓犻亾绾?0s锛堣寖鍥?0-60锛?|
| 杩囨湡鎭㈠ | `reactivateExpiredKeys` 鈥?姣忔 getNext 鍓嶆縺娲诲凡杩囨湡涓存椂绂佺敤 Key |

---

## 鍥涖€佹ā鍧楀垎鏋?
### 4.1 鍗忚杞崲灞?
**鍏ョ珯鍗忚锛圛nboundProtocols锛?*锛氳В鏋愬鎴风璇锋眰涓?`CanonicalRequest`

| 鍗忚 | 鍏ュ彛璺敱 | 瑙ｆ瀽閫昏緫 |
|------|---------|---------|
| OpenAI | `/api/v1/chat/completions` | 鏀寔 string/array content 鈫?content_parts锛涗繚鐣?tool_calls/tool_call_id |
| Anthropic | `/api/anthropic/v1/messages` | x-api-key 璁よ瘉锛沵essages/system/tools 鏄犲皠 |
| Gemini | `/api/gemini/v1beta/models/{model}:generateContent` | contents/parts/systemInstruction 鏄犲皠 |

**鍑虹珯鍗忚锛圤utboundProtocols锛?*锛氬皢 CanonicalRequest 鏋勯€犱负涓婃父璇锋眰

| 鍗忚 | 榛樿鍙傛暟 | 閫忎紶 |
|------|---------|------|
| OpenAI | max_tokens=8192 | tools/tool_choice/temperature 鍏ㄩ噺閫忎紶 |
| Anthropic | max_tokens=4096 | tools/tool_choice/stop_sequences |
| Gemini | generationConfig | tools/toolConfig |

**閫傞厤鍣ㄥ眰锛圓dapters锛?*锛氳繛鎺ヤ笂娓?+ 瑙ｆ瀽娴佸紡鍝嶅簲

| 閫傞厤鍣?| 璁よ瘉鏂瑰紡 | 娴佸紡鍙傛暟 | 瑙ｆ瀽瀛楁 |
|--------|---------|---------|---------|
| OpenAICompatible | Authorization: Bearer | timeout=0, read_timeout=600, keep-alive 15s | delta.content/reasoning_content/tool_calls/usage |
| Anthropic | x-api-key + anthropic-version | 鍚屼笂 | message_delta.output_tokens, mapStopReason |
| Gemini | x-goog-api-key | 鍚屼笂 | candidates/finishReason/usageMetadata |

**缁熶竴涓棿妯″瀷锛圕anonical Support锛?*锛?
- `CanonicalRequestBuilder`锛氬叆绔?鈫?CanonicalRequest锛岃В鏋愬妯℃€?content_parts
- `CanonicalStreamEvent`锛? 绉嶄簨浠讹紙message_start/delta_text/delta_thinking/delta_tool_call/usage/message_end/error锛?- `StreamFormatter`锛欳anonical 鈫?瀹㈡埛绔牸寮忥紙toOpenAI/toGemini/toAnthropic锛夛紝涓ユ牸浜嬩欢椤哄簭

### 4.2 鏍稿績鏈嶅姟灞?
| 鏈嶅姟 | 鑱岃矗 | 琛屾暟 | 鏍稿績鏂规硶 |
|------|------|------|---------|
| **ProxyService** | 浠ｇ悊璋冨害鏍稿績 | 1233 | chatCompletions锛堥檷绾у惊鐜?429鍒嗙被/娴佸紡缁帴/Token浼扮畻锛?|
| **ChannelKeyService** | Key 姹犵鐞?| ~300 | syncChannelKeys/getNextEnabledKey/acquireKeyLease |
| **CircuitBreakerService** | 鐔旀柇淇濇姢 | ~250 | recordSuccess/recordFailure/recoverChannels/markRateLimited |
| **AbilityService** | 娓犻亾璺敱 | ~200 | getChannel/getCandidateChannels/healthFactor/syncChannelAbilities |
| **QuotaService** | 娓犻亾閰嶉 | ~200 | checkQuota/consumeQuota/maybeResetQuota锛堝師瀛愭洿鏂帮級 |
| **ApiKeyService** | 鐢ㄦ埛瀵嗛挜 | ~200 | create/validateBearerToken锛坰ha256 姣斿锛?|
| **HealthCheckService** | 鍋ュ悍妫€鏌?| ~100 | checkDisabledChannels锛堥檺 10 鏉?娆★級 |
| **ProtocolResolverService** | 鍗忚瑙ｆ瀽 | ~50 | resolveUpstreamProtocolCode |

### 4.3 绠＄悊鏈嶅姟灞傦紙CRUD锛?
| 鏈嶅姟 | 琛屾暟 | 涓昏闂 |
|------|------|---------|
| ChannelService | 273 | N+1 鏌ヨ銆乤pi_key 鏄庢枃杩斿洖銆佸垹闄ゆ棤浜嬪姟 |
| MappingService | 356 | SSRF 椋庨櫓锛坅pi_base 鎷兼帴锛夈€乧url 鏈鐢?adapter |
| StatsService | 169 | 姒傝 7 娆＄嫭绔嬫煡璇€佹棤鏃ユ湡鑼冨洿涓婇檺 |
| CategoryService | 122 | N+1 鏌ヨ锛坢appings_count锛夈€佸垹闄ゆ棤浜嬪姟 |
| GroupService | 81 | 纭紪鐮?'default' 鍒ゆ柇銆佸垹闄ゆ棤鍏宠仈娓呯悊 |
| CategoryGroupService | 82 | N+1 鏌ヨ銆佸垹闄ゆ棤浜嬪姟 |
| ModelDiscoveryService | 85 | 鍖归厤閫昏緫杩囧急銆佹棤寮傚父鎹曡幏 |

---

## 浜斻€佽鑼冨悎瑙勬€ф鏌?
### 5.1 CMSPRO 寮€鍙戞鏋跺悎瑙勬€?
| 妫€鏌ラ」 | 鐘舵€?| 璇存槑 |
|--------|------|------|
| 鐩綍闅旂 | 鉁?鍚堣 | 涓ユ牸浣跨敤 `app/Apps/CmsproAiproxy/` 闅旂 |
| 鍛藉悕绌洪棿闅旂 | 鉁?鍚堣 | `App\Apps\CmsproAiproxy` |
| 鏁版嵁搴撻殧绂?| 鉁?鍚堣 | 琛ㄥ墠缂€ `app_cmspro_aiproxy_` |
| 瑙嗗浘闅旂 | 鉁?鍚堣 | 鍛藉悕绌洪棿 `cmspro.aiproxy::` |
| 閰嶇疆闅旂 | 鉁?鍚堣 | `apps.cmspro.aiproxy` 閰嶇疆閿?|
| 璺敱闅旂 | 鉁?鍚堣 | 搴旂敤涓撳睘璺敱鏂囦欢锛岄€氳繃 ServiceProvider 娉ㄥ唽 |
| 搴旂敤绾ц縼绉?| 鉁?鍚堣 | migrations 鐙珛绠＄悊锛孖nstall.php 鍏滃簳 |
| 瀹氭椂浠诲姟 | 鉁?鍚堣 | 娓犻亾鎭㈠ 5min + 鏃ュ織娓呯悊 daily 03:00 |
| 涓嶄镜鍏ユ鏋?| 鉁?鍚堣 | 鏈慨鏀瑰叏灞€妗嗘灦浠ｇ爜 |
| 搴旂敤鏂囨。 | 鉁?鍚堣 | 3 浠芥枃妗ｏ紙搴旂敤/浣跨敤/鎵╁睍锛?|

### 5.2 鏃ユ湡鏃堕棿澶勭悊瑙勮寖

| 妫€鏌ラ」 | 鐘舵€?| 璇存槑 |
|--------|------|------|
| 妯″瀷 $casts 鏃ユ湡鏍煎紡 | 鉁?鍚堣 | 鍏ㄩ儴 11 妯″瀷鍧囬厤缃?`datetime:Y-m-d H:i:s` |
| 鏃?ISO 8601 娈嬬暀 | 鉁?鍚堣 | 鏃?serializeDate 閲嶅啓锛?casts 宸叉弧瓒筹級 |
| 澶栭儴 ISO 8601 鍐欏叆 | 鉁?鍚堣 | ProxyService 澶勭悊涓婃父鍝嶅簲鏃犳棩鏈熷瓧娈靛啓鍏?|
| 鎺у埗鍣ㄤ簩娆℃牸寮忓寲 | 鈿狅笍 杩濊 | ChannelController::keys 鎵嬪姩 format() |

### 5.3 琛ㄨ璁¤鑼?
| 妫€鏌ラ」 | 鐘舵€?| 璇存槑 |
|--------|------|------|
| id 鍩虹瀛楁 | 鉁?鍚堣 | 鍏ㄩ儴琛ㄥ惈 bigIncrements 涓婚敭 |
| status 鍩虹瀛楁 | 鈿狅笍 閮ㄥ垎缂哄け | quotas 琛ㄦ棤 status锛宭ogs 琛ㄦ棤 update_time锛堜笟鍔″悎鐞嗭級 |
| create_time/update_time | 鉁?鍚堣 | 鍏ㄩ儴琛ㄥ惈鏃堕棿瀛楁 |
| 涓婚敭绱㈠紩 | 鉁?鍚堣 | 鍏ㄩ儴琛ㄦ湁涓婚敭 |
| 楂橀鏌ヨ绱㈠紩 | 鉁?鍚堣 | provider/status/priority/channel_id 绛夊潎鏈夌储寮?|
| 鑱斿悎绱㈠紩鏈€宸﹀墠缂€ | 鉁?鍚堣 | 澶嶅悎绱㈠紩璁捐鍚堢悊 |

### 5.4 瑙嗗浘瑙勮寖

| 妫€鏌ラ」 | 鐘舵€?| 璇存槑 |
|--------|------|------|
| @verbatim 鍖呰９ | 鉁?鍚堣 | 鎵€鏈夊惈 Layui 妯℃澘璇硶鐨勮鍥惧潎鍖呰９ |
| 鍏叡璧勬簮寮曠敤 | 鉁?鍚堣 | 缁熶竴寮曠敤 pear.css/layui.js/pear.js |
| Layui 鍒楄〃椤靛竷灞€ | 鉁?鍚堣 | pear-container + layui-card + table 鏍囧噯缁撴瀯 |
| Layui 琛ㄥ崟椤靛竷灞€ | 鉁?鍚堣 | layui-card + layui-form + lay-verify 鏍￠獙 |
| CSRF token 娉ㄥ叆 | 鉁?鍚堣 | $.ajaxSetup 缁熶竴娉ㄥ叆 |

### 5.5 瀹夊叏瑙勮寖

| 妫€鏌ラ」 | 鐘舵€?| 璇存槑 |
|--------|------|------|
| 瀵嗛挜鍔犲瘑瀛樺偍 | 鉁?鍚堣 | ApiKey.key / Channel.api_key 浣跨敤 Crypt 鍔犲瘑 |
| 瀵嗛挜鑴辨晱灞曠ず | 鉁?鍚堣 | 鎻愪緵 getKeyMaskedAttribute 鑴辨晱璁块棶鍣?|
| 鐢ㄦ埛瀵嗛挜 hash 瀛樺偍 | 鉁?鍚堣 | ApiKeyService sha256(secret_hash) |
| 娓犻亾 Key 鏄庢枃瀛樺偍 | 鈿狅笍 杩濊 | ChannelKey.key_value 鏈姞瀵?|
| 鐢ㄦ埛绔?key 鏄庢枃杩斿洖 | 鈿狅笍 杩濊 | UserKeyController::show 杩斿洖瀹屾暣 key |
| 鐢ㄦ埛绔?key 鏄庢枃钀藉簱 | 鈿狅笍 杩濊 | UserKeyController::store 鍚屾椂鍐?key 鍜?secret_hash |
| 鍚庡彴瀵嗛挜鏄庢枃杩斿洖 | 鈿狅笍 杩濊 | UserKeyAdminController::index 杩斿洖瀹屾暣 key |
| ChannelService 杩斿洖 api_key | 鈿狅笍 杩濊 | formatItem 鐩存帴杩斿洖鏄庢枃 api_key |
| Settings api_key 閰嶇疆鏄庢枃 | 鈿狅笍 杩濊 | 閰嶇疆琛?api_key 鏈姞瀵?|

### 5.6 鏉冮檺瑙勮寖

| 妫€鏌ラ」 | 鐘舵€?| 璇存槑 |
|--------|------|------|
| 鏉冮檺鐮佸０鏄?| 鉁?鍚堣 | manifest.json 澹版槑 14 椤规潈闄?|
| 鏉冮檺涓棿浠舵寕杞?| 鉂?杩濊 | admin 璺敱浠?auth:admin锛屾湭鎸?permission 涓棿浠?|
| 鐢ㄦ埛绔暟鎹殧绂?| 鉁?鍚堣 | where('user_id') 璐┛鐢ㄦ埛绔?CRUD |
| 鐢ㄦ埛缁勭櫧鍚嶅崟 | 鈿狅笍 涓嶅畬鏁?| show/destroy/updateStatus 鏈鏌ョ櫧鍚嶅崟 |

---

## 鍏€佹祴璇曡鐩?
### 6.1 娴嬭瘯鐭╅樀

| 娴嬭瘯鏂囦欢 | 瑕嗙洊妯″潡 | 娴嬭瘯鏁?|
|---------|---------|--------|
| AiproxyTestCase | 鍩虹被 | 鈥?|
| KeyThrottleTest | ChannelKeyService锛堣妭娴?杞/闅忔満/闄嶇骇锛?| 9 |
| ProxyFallbackTest | ProxyService锛堥檷绾ч摼璺?鍊欓€夋帓搴?杩炴帴澶辫触涓嶅垏Key锛?| 6 |
| QuotaClassifyFixTest | 429鍒嗙被/绂佺敤鏃堕暱/閲嶈瘯棰勭畻/绉熺害閿?閰嶉鍥為€€ | 11 |
| StructuredFixTest | 缁撴瀯鍖栧瓧娈?鎵嬪姩绂佺敤鍒嗙/娓犻亾闂搁棬/缁熻淇 | 6 |
| ProxyLogFieldsTest | 鏃ュ織瀛楁/Token浼扮畻 | 4 |
| QuotaKeyUsageTest | Key缁村害缁熻/閲嶇疆杩囨护 | 6 |
| RateLimitBackoffTest | 闄愭祦鍐峰嵈/鎯版€ф仮澶?| 3 |
| CategoryBatchDeleteTest | 鎵归噺鍒犻櫎/绾ц仈鍒犻櫎 | 2 |
| UserKeyGroupTest | 鐢ㄦ埛缁勯檺鍒?| 5 |
| LogPageTest | 椤甸潰娓叉煋/API | 2 |
| stress.php | 900QPS 鍘嬫祴锛坮pm/quota/limit 涓夊満鏅級 | 鈥?|

### 6.2 娴嬭瘯璐ㄩ噺璇勪环

- **瑕嗙洊闈?*锛?/10 鈥?瑕嗙洊鍏ㄩ儴鏍稿績妯″潡锛屽洖褰掓祴璇曞鍚戞槑纭?- **鏂█鍏呭垎鎬?*锛?/10 鈥?澶氶噸鏂█锛堢姸鎬佺爜 + DB 鐘舵€?+ JSON 缁撴瀯 + 瀛楁鍊硷級
- **杈圭晫鍦烘櫙**锛?/10 鈥?瑕嗙洊绌烘枃鏈?涓嶅瓨鍦↖D/鏈櫥褰?鍏ㄥ喎鍗?鏃犲€欓€?澶у皬鍐欎笉涓€鑷?骞跺彂
- **缂哄け椤?*锛氭垚鍔熻矾寰勭鍒扮娴嬭瘯锛堟墍鏈?ProxyService 娴嬭瘯鎸囧悜杩炴帴鎷掔粷锛夈€?xx 閿欒銆佷笂娓歌秴鏃躲€侀潪 JSON 鍝嶅簲

---

## 涓冦€侀棶棰樹笌鏀硅繘寤鸿

### 7.1 楂樹紭鍏堢骇闂锛圥0锛?
| # | 闂 | 褰卞搷 | 寤鸿 |
|---|------|------|------|
| 1 | **鏉冮檺涓棿浠舵湭鎸傝浇** 鈥?admin 璺敱浠?`auth:admin`锛屾潈闄愮爜褰㈠悓铏氳 | 瀹夊叏锛氫綆鏉冮檺绠＄悊鍛樺彲鎵ц鎵€鏈夋搷浣?| 璺敱缁勮拷鍔?`permission:admin` 鎴栨寜闇€鎸傝浇鍏蜂綋鏉冮檺鐮?|
| 2 | **鐢ㄦ埛绔?key 鏄庢枃瀛樺偍 + 鏄庢枃杩斿洖** 鈥?store 鍚屾椂鍐?key 鍜?secret_hash锛宻how 杩斿洖瀹屾暣 key | 瀹夊叏锛氭暟鎹簱娉勯湶鍗虫毚闇茬敤鎴峰瘑閽?| 浠呭瓨 secret_hash锛宬ey 浠呭湪 store 鏃朵竴娆℃€ц繑鍥?|
| 3 | **ChannelKey.key_value 鏈姞瀵?* 鈥?澶?Key 姹犲瘑閽ユ槑鏂囧瓨鍌?| 瀹夊叏锛氭暟鎹簱娉勯湶鍗虫毚闇叉笭閬撳瘑閽?| 琛ュ厖鍔犲瘑璁块棶鍣紝涓?Channel.api_key 淇濇寔涓€鑷?|
| 4 | **ChannelService 杩斿洖鏄庢枃 api_key** 鈥?formatItem 鐩存帴杩斿洖 | 瀹夊叏锛氬垪琛?璇︽儏椤垫毚闇插瘑閽?| 鏀圭敤 getApiKeyMaskedAttribute 鑴辨晱 |
| 5 | **LogController::clear 鏃犱繚鎶?* 鈥?truncate 鏃犱簩娆＄‘璁?| 鏁版嵁瀹夊叏锛氳鎿嶄綔涓嶅彲鎭㈠ | 鏀硅蒋鍒犻櫎 + 鏉冮檺鏍￠獙 + 纭鏈哄埗 |

### 7.2 涓紭鍏堢骇闂锛圥1锛?
| # | 闂 | 褰卞搷 | 寤鸿 |
|---|------|------|------|
| 6 | **N+1 鏌ヨ鏅亶** 鈥?CategoryService/ChannelService/CategoryGroupService 鐨?formatItem 涓叧鑱?count() | 鎬ц兘锛氬垪琛ㄩ〉澶ч噺棰濆鏌ヨ | 鏀圭敤 `withCount` 棰勫姞杞?|
| 7 | **绾ц仈鍒犻櫎鏃犱簨鍔?* 鈥?ChannelService/CategoryService/CategoryGroupService/GroupService 鍒犻櫎澶氳〃鏃犱簨鍔?| 鏁版嵁涓€鑷存€э細涓€斿け璐ヤ骇鐢熷鍎挎暟鎹?| 鍖呰９ `DB::transaction` |
| 8 | **鍝嶅簲鏍煎紡涓嶇粺涓€** 鈥?9/13 涓?Admin 鎺у埗鍣ㄦ湭鐢?ApiResponse | 瑙勮寖锛氬墠绔渶鍏煎澶氱鏍煎紡 | 缁熶竴璧?`ApiResponse::success/error` |
| 9 | **RequestRateLimit 姣忔鏌?DB** 鈥?鏃犻厤缃紦瀛?| 鎬ц兘锛氶珮棰戜唬鐞嗘帴鍙?DB 鍘嬪姏 | `Cache::remember` 60s 缂撳瓨 |
| 10 | **SettingsController::index 鏈夊啓鍓綔鐢?* 鈥?璇绘帴鍙ｄ腑 update AdminMenu | 瑙勮寖锛氳鎿嶄綔涓嶅簲鏈夊啓鍓綔鐢?| 绉昏嚦 update 鏂规硶 |
| 11 | **MappingService SSRF 椋庨櫓** 鈥?api_base 鐩存帴鎷兼帴鏈牎楠?| 瀹夊叏锛氬彲琚瀯閫犲唴閮ㄥ湴鍧€鎺㈡祴 | 鏍￠獙 URL scheme + 鍩熷悕鐧藉悕鍗?|
| 12 | **ChannelController 鏃ユ湡浜屾鏍煎紡鍖?* 鈥?keys 鏂规硶鎵嬪姩 format() | 瑙勮寖杩濊 | 渚濊禆妯″瀷 $casts 鐩存帴杈撳嚭 |

### 7.3 浣庝紭鍏堢骇闂锛圥2锛?
| # | 闂 | 寤鸿 |
|---|------|------|
| 13 | GroupService 纭紪鐮?'default' 鍒ゆ柇 | 鏀圭敤甯搁噺/瀛楁鏍囪 |
| 14 | GroupService/CategoryGroupService 鏃犲悕绉板敮涓€鎬ф牎楠?| 琛ュ厖鍞竴鎬ф牎楠?|
| 15 | StatsService 姒傝 7 娆＄嫭绔嬫煡璇?| 鍚堝苟涓轰竴娆¤仛鍚堟煡璇?|
| 16 | ModelDiscoveryService 鍖归厤閫昏緫杩囧急 | 澧炲姞鍏抽敭璇?妯＄硦鍖归厤 |
| 17 | DebugController 鐩存帴 new Service | 鏀圭敤渚濊禆娉ㄥ叆 |
| 18 | UserKeyController::checkGroupAllowed 鏈疮绌?show/destroy/updateStatus | 琛ュ厖鐧藉悕鍗曟鏌?|
| 19 | RequestRateLimit 鍥哄畾绐楀彛绠楁硶 | 鑰冭檻婊戝姩绐楀彛/浠ょ墝妗?|
| 20 | ChannelKey.key_value 鏈姞瀵?| 琛ュ厖 Crypt 鍔犲瘑璁块棶鍣?|

### 7.4 鏂囨。鍚屾闂

| # | 闂 | 寤鸿 |
|---|------|------|
| 21 | 搴旂敤鏂囨。澶撮儴鐗堟湰 3.5.1锛屽疄闄?3.5.2 | 鏇存柊鐗堟湰鍙?|
| 22 | 搴旂敤鏂囨。 ProxyService 鏂规硶绛惧悕鏈夎 | 淇涓?`chatCompletions(array $params, string $clientIp, ?ApiKey $apiKey = null)` |
| 23 | 搴旂敤鏂囨。 abilities 琛ㄧ粨鏋勪笌妯″瀷涓嶇 | 鏇存柊涓?group_name/enabled/priority/weight/tag |
| 24 | 搴旂敤鏂囨。 logs 琛ㄧ己 api_key_id/key_index 瀛楁 | 琛ュ厖 |
| 25 | 浣跨敤鎸囧崡鐗堟湰 3.0.4锛屾粸鍚?5 涓増鏈?| 鏇存柊鑷?3.5.2 |
| 26 | 鎵╁睍鎸囧崡鐗堟湰 3.0.4 | 鏇存柊鑷?3.5.2 |

---

## 鍏€佹€讳綋璇勪环

### 8.1 浼樺娍

1. **鏋舵瀯璁捐浼樼** 鈥?鍥涘眰鍗忚杞崲 + Canonical 缁熶竴涓棿妯″瀷锛岃В鑰︽竻鏅帮紝鎵╁睍鏂板崗璁彧闇€瀹炵幇 Inbound/Outbound Protocol 鎺ュ彛
2. **闄嶇骇鏈哄埗瀹屽杽** 鈥?娓犻亾绾?+ Key 绾у弻灞傞檷绾с€佸叏灞€閲嶈瘯棰勭畻銆?29 鍒嗙被姝㈡崯銆乹uota 杩炲嚮淇濇姢锛岀敓浜х骇瀹归敊鑳藉姏
3. **Key 姹犺皟搴︾簿宸?* 鈥?鍘熷瓙绉熺害鑺傛祦銆佽疆璇㈡寚閽堟敹鏁涖€佹笭閬撶骇 RPM 闂搁棬銆佽繃鏈熻嚜鍔ㄦ仮澶?4. **鐔旀柇淇濇姢鎴愮啛** 鈥?鎵嬪姩/鑷姩绂佺敤鍒嗙銆佹儼鎬ф仮澶嶃€佽繛閫氭€ф祴璇曞崐寮€鎭㈠
5. **娴嬭瘯瑕嗙洊鎵庡疄** 鈥?鍥炲綊娴嬭瘯瀵煎悜銆佸帇娴嬭剼鏈獙璇?900QPS 鍦烘櫙銆佽鐩栧叏閮ㄦ牳蹇冩ā鍧楄竟鐣?6. **瑙勮寖鍚堣搴﹂珮** 鈥?鐩綍/鍛藉悕绌洪棿/鏁版嵁搴?瑙嗗浘/閰嶇疆浜旈噸闅旂銆佹棩鏈熸牸寮忕粺涓€銆佽〃璁捐瑙勮寖
7. **鏂囨。浣撶郴瀹屾暣** 鈥?涓変唤鏂囨。瑕嗙洊搴旂敤/浣跨敤/鎵╁睍锛屾柟娉曠鍚嶅噯纭害楂?
### 8.2 寰呮敼杩?
1. **鏉冮檺鎵ц缂哄け** 鈥?鏉冮檺鐮佸０鏄庡畬鍠勪絾璺敱灞傛湭鎸傝浇涓棿浠讹紝瀹夊叏绌虹獥
2. **瀵嗛挜瀹夊叏涓嶅交搴?* 鈥?Channel/ApiKey 鍔犲瘑鍒颁綅锛屼絾 ChannelKey/UserKey/Settings 鐨勫瘑閽ュ鐞嗘湁閬楁紡
3. **N+1 鏌ヨ鏅亶** 鈥?CRUD 鏈嶅姟鍒楄〃椤垫€ц兘闅愭偅
4. **浜嬪姟淇濇姢涓嶈冻** 鈥?绾ц仈鍒犻櫎/澶氳〃鎿嶄綔缂哄皯浜嬪姟
5. **鍝嶅簲鏍煎紡涓嶇粺涓€** 鈥?绠＄悊鎺у埗鍣?ApiResponse 浣跨敤涓嶅交搴?6. **鏂囨。鍚屾婊炲悗** 鈥?浣跨敤鎸囧崡/鎵╁睍鎸囧崡鐗堟湰鍙蜂弗閲嶆粸鍚?
### 8.3 璇勫垎

| 缁村害 | 璇勫垎 | 璇存槑 |
|------|------|------|
| 鏋舵瀯璁捐 | 9/10 | 鍥涘眰瑙ｈ€?+ Canonical 缁熶竴妯″瀷 |
| 鏍稿績閫昏緫 | 9/10 | 闄嶇骇/鐔旀柇/Key 璋冨害鏈哄埗瀹屽杽 |
| 浠ｇ爜缁勭粐 | 8/10 | 鍒嗗眰娓呮櫚锛岄儴鍒嗘帶鍒跺櫒瓒婂眰鎿嶄綔 Model |
| 瑙勮寖鍚堣 | 7/10 | 妗嗘灦闅旂鍚堣锛屾潈闄?瀹夊叏鏈夌己鍙?|
| 娴嬭瘯瑕嗙洊 | 8/10 | 瑕嗙洊闈㈠箍锛岀己鎴愬姛璺緞娴嬭瘯 |
| 瀹夊叏鎬?| 6/10 | 鏉冮檺涓棿浠剁己澶?+ 瀵嗛挜澶勭悊涓嶅交搴?|
| 鎬ц兘 | 7/10 | 鏍稿績璺緞鏈夌紦瀛橈紝CRUD 璺緞 N+1 |
| 鏂囨。 | 7/10 | 璐ㄩ噺楂樹絾鐗堟湰鍚屾婊炲悗 |

**缁煎悎璇勪环锛?/10** 鈥?杩欐槸涓€涓灦鏋勬垚鐔熴€佹満鍒跺畬鍠勭殑鐢熶骇绾?AI 浠ｇ悊搴旂敤锛屾牳蹇冧唬鐞嗛€昏緫鍜屽閿欐満鍒惰璁′紭绉€锛屼富瑕佹敼杩涚┖闂村湪鏉冮檺鎵ц銆佸瘑閽ュ畨鍏ㄥ拰 CRUD 灞傛€ц兘浼樺寲銆傦拷