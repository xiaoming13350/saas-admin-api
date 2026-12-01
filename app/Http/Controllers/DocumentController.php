<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use App\Models\File;
use App\Models\Folder;


class DocumentController extends Controller
{
    /**文件夹树
     * Notes:
     * User: LJX
     * Date: 2025/5/7
     * Time: 18:16
     * @return \Illuminate\Http\JsonResponse
     */
    public function folderTree()
    {
        try {
            $user = auth('api')->user();
            if (!$user) {
                return jsonErrorReturn('unauthorized', '用户未认证', 401);
            }

            // 获取用户所有文件夹（带层级关系）
            $folders = Folder::where('user_id', $user->id)
                ->select(['id', 'name', 'parent_id', 'path'])
                ->get()
                ->toArray();

            // 构建树形结构
            $tree = $this->buildFolderTree($folders);

            return jsonSuccessReturn($tree, '文件夹树获取成功');

        } catch (\Exception $e) {
            return jsonErrorReturn('server_error', $e->getMessage(), 500);
        }
    }

    /**
     * Notes:文件管理列表
     * User: LJX
     * Date: 2025/5/7
     * Time: 18:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function list(Request $request)
    {
        $folderId = $request->input('id');
        $name = $request->input('name');

        // 文件查询
        $filesQuery = File::query()
            ->select([
                'id',
                'name',
                'extension as type',
                'size',
                'user_id',
                'updated_at',
                DB::raw("'file' as item_type"),
                'path'
            ])
            ->where('status', 1)
            ->when($folderId, function ($query) use ($folderId) {
                return $query->where('folder_id', $folderId);
            }, function ($query) {
                return $query->where('folder_id', 0); // 根目录文件
            })
            ->when($name, function ($query) use ($name) {
                // 支持中英文模糊搜索
                return $query->where('name', 'LIKE', '%' . trim($name) . '%');
            });

        // 文件夹查询
        $foldersQuery = Folder::query()
            ->select([
                'id',
                'name',
                DB::raw("'folder' as type"),
                DB::raw("0 as size"),
                'user_id',
                'updated_at',
                DB::raw("'folder' as item_type"),
                DB::raw("NULL as path") // 补齐第8个字段
            ])
            ->where('status', 1)
            ->when($folderId, function ($query) use ($folderId) {
                return $query->where('parent_id', $folderId);
            }, function ($query) {
                return $query->where('parent_id', 0); // 根目录文件夹
            })->when($name, function ($query) use ($name) {
                // 中文拼音首字母搜索支持
                return $query->where(function ($q) use ($name) {
                    $trimmed = trim($name);
                    $q->where('name', 'LIKE', "%{$trimmed}%")
                        ->orWhere('pinyin', 'LIKE', "{$trimmed}%"); // 需有拼音字段
                });
            });

        // 合并结果并排序
        $combined = $filesQuery->unionAll($foldersQuery)
            ->orderBy('updated_at', 'desc')
            ->get();

        // 关联用户信息
        $result = $combined->map(function ($item) {
            return [
                'id' => $item->id,
                'name' => $item->name,
                'type' => $item->type,
                'size' => $item->size,
                'uploader' => AdminUser::where('id', $item->user_id)->value('username'),
                'updated_at' => $item->updated_at,
                'item_type' => $item->item_type,
                'url' => $item->item_type === 'file'
                    ? asset('documents/' . ltrim($item->path, '/')) // 修正：保留完整相对路径
                    : null
            ];
        });

        return jsonSuccessReturn(['list' => $result], '文件列表获取成功');

    }

    /**
     * Notes:上传文件
     * User: LJX
     * Date: 2025/5/7
     * Time: 16:13
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function fileUpload(Request $request)
    {
        $admin = auth('api')->user();
        if (!$admin) {
            return jsonErrorReturn('authExistError');
        }
        $uploadedFiles = [];
        $failedFiles = [];
        $validator = validator($request->all(), [
            'folder_id' => [
                'nullable',
                'integer',
                function ($attribute, $value, $fail) {
                    if ($value != 0 && !Folder::where('id', $value)->exists()) {
                        $fail('文件夹不存在');
                    }
                }
            ],
            'files' => [
                'required',
                'array',
                'max:5', // 限制单次最多5个文件
            ],
            'files.*' => [ // 每个文件的验证规则
                'file',
                'max:107374182400', // 单个文件最大100GB
            ]
        ], [
            // 错误提示
            'folder_id.integer' => '文件夹ID格式错误',
            'folder_id.exists' => '文件夹不存在或已被删除',
            'files.required' => '请选择要上传的文件',
            'files.max' => '单次最多上传5个文件',
            'files.*.file' => '存在无效的文件',
            'files.*.max' => '单个文件不能超过100GB'
        ], [
            'folder_id' => '目标文件夹',
            'files' => '上传文件'
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        try {
            DB::beginTransaction();

            $folderId = null;
            $storagePath = '';

            if ($request->filled('folder_id')) {
                if ($request->folder_id != 0) {
                    $folder = Folder::lockForUpdate()->find($request->folder_id);
                    if (!$folder) {
                        DB::rollBack();   // 显式回滚
                        return jsonErrorReturn('fail', '文件夹不存在！');
                    }
                    $storagePath = $folder->path;
                    $folderId = $folder->id;
                }
            }

            foreach ($request->file('files') as $index => $file) {
                $fileRecord = null;
                $fullPath = '';

                try {
                    $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                    $extension = strtolower($file->getClientOriginalExtension()) ?: 'bin';

                    $filename = $this->generateUniqueFilename($storagePath, $originalName, $extension);
                    $fullPath = trim($storagePath . '/' . $filename, '/');

                    $dbFilename = $this->generateUniqueDbName(
                        originalName: $originalName,
                        extension: $extension,
                        folderId: $folderId ?? 0
                    );

                    $file->storeAs($storagePath, $filename, 'documents');

                    $fileRecord = File::create([
                        'name' => $dbFilename,
                        'folder_id' => $folderId ?? 0,
                        'path' => $fullPath,
                        'user_id' => $admin->id,
                        'size' => $file->getSize(),
                        'extension' => $extension,
                        'download_count' => 0,
                        'status' => 1
                    ]);

                    $uploadedFiles[] = [
                        'id' => $fileRecord->id,
                        'name' => $filename,
                        'url' => Storage::disk('documents')->url($fullPath),
                        'path' => $fullPath,   // 加上，供后续清理用
                    ];

                } catch (\Exception $e) {
                    $failedFiles[$file->getClientOriginalName()] = $e->getMessage();

                    // 用 !empty 判断，避免 $fullPath='' 时误操作
                    if (!empty($fullPath) && Storage::disk('documents')->exists($fullPath)) {
                        Storage::disk('documents')->delete($fullPath);
                    }
                    continue;
                }
            }

            // 部分失败：回滚数据库 + 删除已成功的物理文件
            if (!empty($failedFiles)) {
                DB::rollBack();

                foreach ($uploadedFiles as $file) {
                    if (!empty($file['path']) && Storage::disk('documents')->exists($file['path'])) {
                        Storage::disk('documents')->delete($file['path']);
                    }
                }

                $errorMsg = '部分文件上传失败：';
                foreach ($failedFiles as $name => $reason) {
                    $errorMsg .= "{$name} ({$reason}), ";
                }
                return jsonErrorReturn('fail', rtrim($errorMsg, ', '));
            }

            DB::commit();
            return jsonSuccessReturn($uploadedFiles, '文件上传成功');

        } catch (\Exception $e) {
            DB::rollBack();

            foreach ($uploadedFiles as $file) {
                if (!empty($file['path']) && Storage::disk('documents')->exists($file['path'])) {
                    Storage::disk('documents')->delete($file['path']);
                }
            }
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }

    public function fileRename(Request $request)
    {
        // 基础参数验证
        $baseValidator = validator($request->only('id'), [
            'id' => 'required|integer|exists:files,id,status,1'
        ], [
            'id.required' => '文件ID不能为空',
            'id.integer' => '文件ID必须是整数',
            'id.exists' => '文件不存在或已被删除'
        ]);

        if ($baseValidator->fails()) {
            return jsonErrorReturn('fail', $baseValidator->errors()->first());
        }

        // 获取文件记录并加锁
        $file = File::lockForUpdate()->find($request->id);

        // 解析文件名和扩展名
        $newName = pathinfo($request->name, PATHINFO_FILENAME);
        $newExtension = pathinfo($request->name, PATHINFO_EXTENSION);

        // 主验证逻辑
        $validator = validator($request->all(), [
            'name' => [
                'required',
                'string',
                'max:255',
                'regex:/^[\p{L}\p{N}\s_\-]+(\.[\p{L}\p{N}]+)*$/u',  // 支持多级扩展名
                Rule::unique('files')->where(function ($query) use ($file, $newName, $newExtension) {
                    return $query->where('folder_id', $file->folder_id)
                        ->where('name', $newName)
                        ->where('extension', $newExtension)
                        ->where('status', 1);
                })->ignore($file->id)
            ]
        ], [
            'name.required' => '文件名不能为空',
            'name.string' => '名称必须为有效字符串',
            'name.max' => '名称长度不能超过255个字符',
            'name.regex' => '名称格式不正确（允许中文、字母、数字、下划线、连字符和点分隔的扩展名）',
            'name.unique' => '同级目录下已存在同名文件',
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        // 路径处理
        $oldPath = $file->path;
        $newFileName = $request->name;
        $newPath = dirname($oldPath) . '/' . $newFileName;

        try {
            DB::beginTransaction();

            // 更新数据库记录
            $file->update([
                'name' => $newName,
                'extension' => $newExtension,
                'path' => $newPath
            ]);

            // 物理文件重命名
            Storage::disk('documents')->move($oldPath, $newPath);

            DB::commit();
            return jsonSuccessReturn(['new_path' => $newPath], '文件重命名成功');

        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', '操作失败：' . $e->getMessage());
        }
    }

    /**
     * Notes:删除文件夹接口
     * User: LJX
     * Date: 2023/6/30
     * Time: 11:29
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function fileDestroy(Request $request)
    {
        $id = $request->input('id', '');
        if ($id) {

            $Folder = File::find($id);
            if (!$Folder) {
                return jsonErrorReturn('fail', '文件不存在！');
            }
            $info = [
                'status' => 2,
                'updated_at' => now(),
            ];
            try {
                DB::beginTransaction();

                if ($Folder->update($info)) {

                    //TODO...
                    DB::commit();
                    return jsonSuccessReturn([], '删除成功');
                } else {
                    DB::rollback();
                    return jsonErrorReturn('fail', '删除失败！');
                }
            } catch (\Exception $e) {
                DB::rollback();
                return jsonErrorReturn('fail', $e->getMessage());
            }

        } else {
            return jsonErrorReturn('fail', '无效的Id！');
        }
    }

// 增强版唯一文件名生成
    private function generateUniqueFilename($path, $basename, $extension)
    {
        $counter = 0;
        $originalBasename = $basename;

        do {
            $filename = $counter > 0
                ? "{$originalBasename} ({$counter}).{$extension}"
                : "{$originalBasename}.{$extension}";

            $exists = Storage::disk('documents')
                ->exists("{$path}/{$filename}");

            $counter++;
        } while ($exists && $counter < 100); // 最多尝试100次

        if ($counter >= 100) {
            throw new \Exception('无法生成唯一文件名');
        }

        return $filename;
    }

    public function generateUniqueDbName(string $originalName, string $extension, $folderId): string
    {
        $baseName = pathinfo($originalName, PATHINFO_FILENAME);
        $extension = pathinfo($originalName, PATHINFO_EXTENSION) ?: $extension;

        // 获取所有可能匹配的记录
        $existing = File::select('name')
            ->where('folder_id', $folderId)
            ->where('extension', $extension)
            ->get();

        $maxNumber = 0;
        $pattern = '/^' . preg_quote($baseName, '/') . '(?:\((\d+)\))?\.' . preg_quote($extension, '/') . '$/';

        foreach ($existing as $file) {
            if (preg_match($pattern, $file->name, $matches)) {
                $currentNumber = isset($matches[1]) ? (int)$matches[1] : 0;
                $maxNumber = max($maxNumber, $currentNumber);
            }
        }

        // 生成新文件名
        if ($maxNumber > 0) {
            return "{$baseName}({$maxNumber}).{$extension}";
        }

        // 检查原始名称是否存在
        $exists = File::where('folder_id', $folderId)
            ->where('name', $originalName)
            ->where('extension', $extension)
            ->exists();

        return $exists ? "{$baseName}(1).{$extension}" : $originalName;
    }

    /**
     * Notes:新建文件夹
     * User: LJX
     * Date: 2025/5/7
     * Time: 18:15
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function folderCreate(Request $request)
    {
        $admin = auth('api')->user();
        if (!$admin) {
            return jsonErrorReturn('authExistError');
        }
        $validator = validator($request->all(), [
            'name' => [
                'required',
                'string',
                'max:255',
                'regex:/^[\w\s-]+$/u',
                Rule::unique('folders')->where(function ($query) use ($request) {
                    return $query->where(['parent_id' => $request->parent_id, 'status' => 1]);
                })
            ],
            'parent_id' => 'nullable|exists:folders,id'
        ], [
            // 字段通用提示
            'name.required' => '文件夹名称不能为空',
            'name.string' => '名称必须为有效字符串',
            'name.max' => '名称长度不能超过255个字符',
            'name.regex' => '名称包含非法字符（只允许中文、字母、数字、下划线、连字符和空格）',

            'parent_id.exists' => '指定的父目录不存在',

            // Unique规则的特殊提示
            'name.unique' => '该目录下已存在同名文件夹',

            // 备用通用提示
            'required' => ':attribute 为必填字段',
            'string' => ':attribute 必须为字符串',
        ], [
            // 字段名称映射
            'name' => '文件夹名称',
            'parent_id' => '父目录'
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $physicalPath = $this->generatePhysicalPath($request->name, $request->parent_id);
        if (Storage::disk('documents')->exists($physicalPath)) {
            return jsonErrorReturn('fail', '文件夹已存在！');
        }
        $info = [
            'name' => $request->name,
            'parent_id' => $request->parent_id ?? 0,
            'path' => $physicalPath,
            'user_id' => $admin->id,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        try {
            DB::beginTransaction();

            if (Folder::create($info)) {
                Storage::disk('documents')->makeDirectory($physicalPath);
                DB::commit();
                return jsonSuccessReturn([], '创建成功');
            } else {
                DB::rollback();
                return jsonErrorReturn('fail', '创建失败！');
            }
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }

    /**
     * Notes:重命名文件夹
     * User: LJX
     * Date: 2025/5/7
     * Time: 18:15
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function folderRename(Request $request)
    {
        // 先验证基础字段
        $baseValidator = validator($request->only('id'), [
            'id' => 'required|integer|exists:folders,id'
        ], [
            'id.required' => '文件夹ID不能为空',
            'id.integer' => '文件夹ID必须是整数',
            'id.exists' => '文件夹不存在或已被删除'
        ]);

        if ($baseValidator->fails()) {
            return jsonErrorReturn('fail', $baseValidator->errors()->first());
        }

        // 获取有效文件夹实例
        $folder = Folder::lockForUpdate()->find($request->id);

        // 主验证逻辑
        $validator = validator($request->all(), [
            'name' => [
                'required',
                'string',
                'max:255',
                'regex:/^[\p{L}\p{N}\s_\-\.]+$/u',
                Rule::unique('folders', 'name')->where(function ($query) use ($folder) {
                    return $query->where('parent_id', $folder->parent_id)
                        ->where('status', 1);
                })->ignore($folder->id)
            ]
        ], [
            'name.required' => '文件夹名称不能为空',
            'name.string' => '名称必须为有效字符串',
            'name.max' => '名称长度不能超过255个字符',
            'name.regex' => '名称包含非法字符（只允许中文、字母、数字、下划线、连字符和空格）',
            'name.unique' => '同级目录下已存在同名文件夹',
        ], [
            'name' => '文件夹名称'
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        // 获取文件夹记录
        $folder = Folder::find($request->id);
        $parentId = $folder->parent_id;
        $oldPath = $folder->path;
        // 生成新路径
        $newPath = $this->generatePhysicalPath($request->name, $parentId);

        if (Storage::disk('documents')->exists($newPath)) {
            return jsonErrorReturn('fail', '文件夹已存在！');
        }

        $info = [
            'name' => $request->name,
            'path' => $newPath
        ];
        try {
            DB::beginTransaction();

            if ($folder->update($info)) {
                Storage::disk('documents')->move($oldPath, $newPath);
                DB::commit();
                return jsonSuccessReturn([], '编辑成功');
            } else {
                DB::rollback();
                return jsonErrorReturn('fail', '编辑失败！');
            }
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }


    /**
     * Notes:删除文件夹接口
     * User: LJX
     * Date: 2023/6/30
     * Time: 11:29
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function folderDestroy(Request $request)
    {
        $id = $request->input('id', '');
        if ($id) {

            $Folder = Folder::find($id);
            if (!$Folder) {
                return jsonErrorReturn('fail', '文件夹不存在！');
            }
            // 获取文件夹ID=123的所有子孙文件夹ID
            $subIds = $this->getAllSubfolderIds($id);
            array_push($subIds, (int)$id);
            $info = [
                'status' => 2,
                'updated_at' => now(),
            ];
            try {
                DB::beginTransaction();

                if (Folder::whereIn('id', $subIds)->update($info)) {//删除所有下属文件夹
                    File::where(['status' => 1])->whereIn('folder_id', $subIds)->update(['status' => 2, 'updated_at' => now()]);//删除所有下属文件
                    //TODO...
                    DB::commit();
                    return jsonSuccessReturn([], '删除成功');
                } else {
                    DB::rollback();
                    return jsonErrorReturn('fail', '删除失败！');
                }
            } catch (\Exception $e) {
                DB::rollback();
                return jsonErrorReturn('fail', $e->getMessage());
            }

        } else {
            return jsonErrorReturn('fail', '无效的Id！');
        }
    }


    /**
     * 将扁平数据转换为树形结构
     */
    private function buildFolderTree(array $elements, $parentId = null): array
    {
        $branch = [];

        foreach ($elements as $element) {
            // 适配数据库设计：parent_id为null或0表示根目录
            $currentParent = $element['parent_id'] ?? 0;
            if ((int)$currentParent === (int)$parentId) {
                $children = $this->buildFolderTree($elements, $element['id']);
                $node = [
                    'id' => $element['id'],
                    'name' => $element['name'],
                    'parent_id' => $element['parent_id'],
                    'path' => $element['path'],
                    'has_children' => !empty($children)
                ];

                if (!empty($children)) {
                    $node['children'] = $children;
                }

                $branch[] = $node;
            }
        }

        return $branch;
    }

    // 生成物理路径
    private function generatePhysicalPath($name, $parentId = null)
    {
        $basePath = $parentId
            ? Folder::find($parentId)->path
            : '';

        // 自定义过滤规则（保留大小写）
        $sanitizedName = preg_replace('/[^\p{L}\p{N}_\-. ]/u', '', $name); // 保留多语言字符
        $sanitizedName = str_replace(' ', '-', trim($sanitizedName));      // 空格转连字符
        $sanitizedName = preg_replace('/-{2,}/', '-', $sanitizedName);     // 去除连续连字符

        // 处理空名称的情况
        if (empty($sanitizedName)) {
            $sanitizedName = 'Untitled-' . Str::random(6);
        }

        return rtrim($basePath . '/' . $sanitizedName, '/');
    }

    /**
     * 递归获取所有子文件夹ID（包含多级嵌套）
     * @param int $folderId 当前文件夹ID
     * @param int $maxDepth =10 最大递归深度防止死循环
     * @return array
     */
    private function getAllSubfolderIds(int $folderId, int $maxDepth = 10): array
    {
        // 安全机制防止无限递归
        if ($maxDepth <= 0) {
            return [];
        }

        // 获取直接子文件夹（状态有效）
        $immediateChildren = Folder::where('parent_id', $folderId)
            ->where('status', 1)
            ->pluck('id')
            ->toArray();

        // 递归获取子文件夹的子文件夹
        $nestedChildren = [];
        foreach ($immediateChildren as $childId) {
            $nestedChildren = array_merge(
                $nestedChildren,
                $this->getAllSubfolderIds($childId, $maxDepth - 1)
            );
        }

        return array_unique(array_merge($immediateChildren, $nestedChildren));
    }


}
