# Antigravity Two-Way Sync System (Home <-> Office)

Yeh tool Home aur Office PC ke darmian conversations ko safely merge aur sync karne ke liye banaya gaya hai.

---

## 📁 Files:
1. **`1_Sync_Office_To_Home.bat`**:
   - Jab aap Office ki latest backup zip extract karke Home PC par laate hain (`C:\Users\abdul\.gemini\gemini\.gemini\antigravity`).
   - Sirf is file ko double click karein: yeh automatically sari new/updated chats, brain files, FTS titles, aur workspace paths (`wamp64` se `laragon`) sync kar dega.
   - Live Antigravity server ko RPC bhej kar dropdown mein live titles update kar deta hai.

2. **`2_Export_Home_Bundle_For_Office.bat`**:
   - Jab aap Home PC par kaam kar lein aur chahein ke kal Office ja kar wahi se resume karein.
   - Is file ko double click karein: yeh Desktop par `Antigravity_Sync_Bundle.zip` create kar dega.
   - Is zip file ko USB ya Drive par copy karein aur Office le jayen.

3. **`3_Import_Bundle.bat`**:
   - Office PC par (ya Home PC par) zip bundle ko import karne ke liye.
   - Double click karein aur zip file ka path drag-and-drop karein.

4. **`sync_antigravity.py`**:
   - Main Python engine jo FTS index, Protobuf summaries, step counts, conflict resolution, aur language server RPC live sync handle karta hai.

---

## 🔒 Safe Guarantees:
- **Zero Data Loss:** Puraani chats kabhi delete nahi hoti.
- **Smart Merge:** Agar koi chat dono jagha mojood hai to zyada steps wali chat keep hoti hai.
- **Title Protection:** Raw prompts ya "Untitled Conversation" ka issue permanently solved hai.
- **Protected Chats:** Home PC ki personal chats (`c19f0dfe` current chat, `d2a6411b` prefix settings) hamesha safe rehti hain.
